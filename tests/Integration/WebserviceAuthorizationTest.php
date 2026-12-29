<?php

namespace Tests\Integration;

use Cache;
use Codeception\Test\Unit;
use Configuration;
use Contact;
use Context;
use Customer;
use Db;
use Language;
use ObjectModel;
use ReflectionClass;
use Shop;
use Tests\Support\UnitTester;
use Throwable;
use Tools;
use WebserviceKey;
use WebserviceOutputBuilder;
use WebserviceRequest;

/**
 * Uses the Integration suite's configured shop database and real resource models.
 * Fixture changes are rolled back and request/context state is restored per test.
 */
class WebserviceAuthorizationTest extends Unit
{
    /** @var UnitTester */
    protected UnitTester $tester;

    private $savedStatics = [];
    private $savedContext;
    private $savedProtocol;
    private $database;
    private $transactionStarted = false;
    private $request;
    private $output;
    private $tag;
    private $groupA;
    private $groupB;
    private $shopA;
    private $shopB;
    private $shopC;
    private $customerA;
    private $customerB;
    private $customerC;
    private $contactB;
    private $keyA;
    private $keyAll;

    protected function _before()
    {
        foreach ([
            [Shop::class, 'shops'],
            [Shop::class, 'context'],
            [Shop::class, 'context_id_shop'],
            [Shop::class, 'context_id_shop_group'],
            [ObjectModel::class, 'cache_objects'],
            [WebserviceRequest::class, '_instance'],
            [WebserviceRequest::class, 'shopIDs'],
        ] as [$class, $name]) {
            $property = (new ReflectionClass($class))->getProperty($name);
            $property->setAccessible(true);
            $this->savedStatics[] = [$property, $property->getValue()];
        }
        $context = Context::getContext();
        $this->savedContext = [$context->shop, $context->employee, $context->controller];
        $this->savedProtocol = $_SERVER['SERVER_PROTOCOL'] ?? null;
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $this->database = Db::getInstance();

        try {
            $this->assertSame($this->database, Db::readOnly(), 'The test shop must use the same database connection for reads and writes.');
            $this->transactionStarted = $this->database->getLink()->beginTransaction();
            $this->assertTrue($this->transactionStarted);
            $context->employee = null;
            $context->controller = null;
            $this->setProperty(ObjectModel::class, 'cache_objects', false);

            $this->tag = 'ws-'.bin2hex(random_bytes(6));
            $this->groupA = $this->createGroup('A');
            $this->groupB = $this->createGroup('B');
            $this->shopA = $this->createShop($this->groupA, 'A');
            $this->shopB = $this->createShop($this->groupA, 'B');
            $this->shopC = $this->createShop($this->groupB, 'C');
            Shop::cacheShops(true);
            Shop::setContext(Shop::CONTEXT_SHOP, $this->shopA);
            $context->shop = new Shop($this->shopA);

            $this->customerA = $this->createCustomer($this->shopA, 'Alice');
            $this->customerB = $this->createCustomer($this->shopB, 'Bob');
            $this->customerC = $this->createCustomer($this->shopC, 'Carol');
            $this->createContact($this->shopA);
            $this->contactB = $this->createContact($this->shopB);
            $this->keyA = $this->createKey([$this->shopA]);
            $this->keyAll = $this->createKey(Shop::getShops(true, null, true));

            Shop::setContext(Shop::CONTEXT_SHOP, $this->shopA);
            $this->request = new WebserviceRequest();
            $this->output = new WebserviceOutputBuilder('http://localhost/api/');
            $this->setProperty($this->request, 'objOutput', $this->output);
            $this->setProperty(WebserviceRequest::class, '_instance', $this->request);
            WebserviceRequest::$shopIDs = [$this->shopA];
            $this->useResource(Customer::class, 'customers');
        } catch (Throwable $error) {
            $this->_after();
            throw $error;
        }
    }

    protected function _after()
    {
        if (!$this->savedStatics) {
            return;
        }
        try {
            if ($this->transactionStarted) {
                $this->database->getLink()->rollBack();
                $this->transactionStarted = false;
            }
        } finally {
            [$shop, $employee, $controller] = $this->savedContext;
            $context = Context::getContext();
            $context->shop = $shop;
            $context->employee = $employee;
            $context->controller = $controller;
            foreach (array_reverse($this->savedStatics) as [$property, $value]) {
                $property->setValue(null, $value);
            }
            $this->savedStatics = [];
            if ($this->savedProtocol === null) {
                unset($_SERVER['SERVER_PROTOCOL']);
            } else {
                $_SERVER['SERVER_PROTOCOL'] = $this->savedProtocol;
            }
            Cache::clean('objectmodel_*');
        }
    }

    public function testAllShopsRequiresEveryShopGrant()
    {
        $this->assertFalse($this->authorize(['id_shop' => 'all'], $this->keyA));
        $this->assertSame(403, $this->output->getStatusInt());
    }

    public function testGroupSelectionRequiresEveryShopGrant()
    {
        $this->assertFalse($this->authorize(['id_group_shop' => $this->groupA], $this->keyA));
        $this->assertSame(403, $this->output->getStatusInt());
    }

    public function testExplicitAuthorizedShopStillWorks()
    {
        $this->assertTrue($this->authorize(['id_shop' => $this->shopA], $this->keyA));
    }

    public function testKeyGrantedAllShopsCanSelectAll()
    {
        $this->assertTrue($this->authorize(['id_shop' => 'all'], $this->keyAll));
    }

    public function testKeyWithoutShopGrantsIsDenied()
    {
        $this->assertFalse($this->authorize(['id_shop' => $this->shopA], bin2hex(random_bytes(16))));
        $this->assertSame(403, $this->output->getStatusInt());
    }

    public function testNonexistentShopIsDenied()
    {
        $missingId = (int)$this->database->getValue('SELECT MAX(id_shop) FROM `'._DB_PREFIX_.'shop`') + 1;
        $this->assertFalse($this->authorize(['id_shop' => $missingId], $this->keyAll));
        $this->assertSame(404, $this->output->getStatusInt());
    }

    public function testEmptyShopSelectionIsDenied()
    {
        WebserviceRequest::$shopIDs = [];
        $this->assertFalse($this->tester->invokeMethod($this->request, 'shopHasRight', [$this->keyA]));
    }

    public function testCustomerListRemainsShopScoped()
    {
        $this->assertSame([$this->customerA], $this->objectIds($this->request->getFilteredObjectList()));
    }

    public function testCustomerDetailOutsideShopIsDenied()
    {
        $this->request->urlSegment = ['customers', $this->customerC];
        $this->assertSame([], $this->request->getFilteredObjectDetails());
        $this->assertSame(404, $this->output->getStatusInt());
    }

    public function testAuthorizedCustomerDetailStillWorks()
    {
        $this->request->urlSegment = ['customers', $this->customerA];
        $this->assertSame([$this->customerA], $this->objectIds($this->request->getFilteredObjectDetails()));
    }

    public function testCustomerSharingWithinGroupIsPreserved()
    {
        $this->enableCustomerSharing();
        $this->assertSame([$this->customerA, $this->customerB], $this->objectIds($this->request->getFilteredObjectList()));
        $this->request->urlSegment = ['customers', $this->customerB];
        $this->assertSame([$this->customerB], $this->objectIds($this->request->getFilteredObjectDetails()));
    }

    public function testSharingNeverIncludesAnotherGroup()
    {
        $this->enableCustomerSharing();
        $this->request->urlSegment = ['customers', $this->customerC];
        $this->assertSame([], $this->request->getFilteredObjectDetails());
    }

    public function testSchemaAndFiltersCannotBypassDetailAuthorization()
    {
        $this->request->urlSegment = ['customers', $this->customerC];
        $this->request->urlFragments = ['schema' => 'blank', 'filter' => ['id' => $this->customerA]];
        $this->assertSame([], $this->request->getFilteredObjectDetails());
    }

    public function testListLimitDoesNotRestrictLaterDetailAuthorization()
    {
        $this->enableCustomerSharing();
        $this->request->urlFragments = ['limit' => 1];
        $listed = $this->objectIds($this->request->getFilteredObjectList());
        $this->assertCount(1, $listed);
        $other = $listed[0] === $this->customerA ? $this->customerB : $this->customerA;
        $this->request->urlSegment = ['customers', $other];
        $this->assertSame([$other], $this->objectIds($this->request->getFilteredObjectDetails()));
    }

    public function testForeignCustomerPutHasNoSideEffects()
    {
        $before = $this->customerRow($this->customerC);
        $this->assertFalse($this->saveXml('PUT', $this->customerXml($this->customerC, 'Changed')));
        $this->assertSame($before, $this->customerRow($this->customerC));
    }

    public function testBatchPutChecksAllIdsBeforeWriting()
    {
        $beforeA = $this->customerRow($this->customerA);
        $beforeC = $this->customerRow($this->customerC);
        $xml = $this->batchXml([
            $this->customerElement($this->customerA, 'Changed'),
            $this->customerElement($this->customerC, 'Changed'),
        ]);
        $this->assertFalse($this->saveXml('PUT', $xml));
        $this->assertSame($beforeA, $this->customerRow($this->customerA));
        $this->assertSame($beforeC, $this->customerRow($this->customerC));
    }

    public function testAuthorizedPutStillWorks()
    {
        $this->assertTrue($this->saveXml('PUT', $this->customerXml($this->customerA, 'Updated')));
        $this->assertSame('Updated', $this->customerRow($this->customerA)['firstname']);
    }

    public function testSharedCustomerPutStillWorks()
    {
        $this->enableCustomerSharing();
        $this->assertTrue($this->saveXml('PUT', $this->customerXml($this->customerB, 'Updated')));
        $row = $this->customerRow($this->customerB);
        $this->assertSame('Updated', $row['firstname']);
        $this->assertSame($this->shopB, (int)$row['id_shop']);
    }

    public function testForeignCustomerDeleteHasNoSideEffects()
    {
        $before = $this->customerRow($this->customerC);
        $this->deleteIds([$this->customerC]);
        $this->assertSame(404, $this->output->getStatusInt());
        $this->assertSame($before, $this->customerRow($this->customerC));
    }

    public function testBatchDeleteChecksAllIdsBeforeWriting()
    {
        $beforeA = $this->customerRow($this->customerA);
        $beforeC = $this->customerRow($this->customerC);
        $this->deleteIds([$this->customerA, $this->customerC]);
        $this->assertSame($beforeA, $this->customerRow($this->customerA));
        $this->assertSame($beforeC, $this->customerRow($this->customerC));
    }

    public function testAuthorizedDeleteStillWorks()
    {
        $this->deleteIds([$this->customerA]);
        $this->assertSame([], $this->request->errors);
        $this->assertFalse($this->customerRow($this->customerA));
    }

    public function testPutCannotMoveCustomerToUnauthorizedShop()
    {
        $before = $this->customerRow($this->customerA);
        $xml = $this->customerXml($this->customerA, 'Changed', ['id_shop' => $this->shopC]);
        $this->assertFalse($this->saveXml('PUT', $xml));
        $this->assertSame($before, $this->customerRow($this->customerA));
    }

    public function testPostCannotCreateCustomerInUnauthorizedShop()
    {
        $before = $this->customerCount();
        $xml = $this->customerXml(null, 'New', ['id_shop' => $this->shopC]);
        $this->assertFalse($this->saveXml('POST', $xml));
        $this->assertSame($before, $this->customerCount());
    }

    public function testPutCannotMoveCustomerToUnauthorizedGroup()
    {
        $before = $this->customerRow($this->customerA);
        $xml = $this->customerXml($this->customerA, 'Changed', ['id_shop_group' => $this->groupB]);
        $this->assertFalse($this->saveXml('PUT', $xml));
        $this->assertSame($before, $this->customerRow($this->customerA));
    }

    public function testBatchOwnershipChangesAreCheckedBeforeWriting()
    {
        $other = $this->createCustomer($this->shopA, 'Another');
        $before = $this->customerRow($this->customerA);
        $xml = $this->batchXml([
            $this->customerElement($this->customerA, 'Changed'),
            $this->customerElement($other, 'Changed', ['id_shop' => $this->shopC]),
        ]);
        $this->assertFalse($this->saveXml('PUT', $xml));
        $this->assertSame($before, $this->customerRow($this->customerA));
        $this->assertSame('Another', $this->customerRow($other)['firstname']);
    }

    public function testAllShopKeyCanMoveCustomerBetweenAuthorizedShops()
    {
        $this->assertTrue($this->authorize(['id_shop' => 'all'], $this->keyAll));
        $xml = $this->customerXml($this->customerA, 'Moved', ['id_shop' => $this->shopC]);
        $this->assertTrue($this->saveXml('PUT', $xml));
        $row = $this->customerRow($this->customerA);
        $this->assertSame('Moved', $row['firstname']);
        $this->assertSame($this->shopC, (int)$row['id_shop']);
        $this->assertSame($this->groupB, (int)$row['id_shop_group']);
    }

    public function testPostDefaultsToRequestedShopInsteadOfHostShop()
    {
        $this->assertTrue($this->authorize(['id_shop' => $this->shopB], $this->keyAll));
        $this->assertTrue($this->saveXml('POST', $this->customerXml(null, 'New')));
        $created = $this->request->objects[0];
        $row = $this->customerRow($created->id);
        $this->assertSame($this->shopB, (int)$row['id_shop']);
        $this->assertSame($this->groupA, (int)$row['id_shop_group']);
    }

    public function testAssociatedResourceUsesRequestedShopInsteadOfHostShop()
    {
        $this->useResource(Contact::class, 'contacts');
        Shop::setContext(Shop::CONTEXT_SHOP, $this->shopB);
        WebserviceRequest::$shopIDs = [$this->shopB];
        $this->request->urlSegment = ['contacts', $this->contactB];
        $this->assertSame([$this->contactB], $this->objectIds($this->request->getFilteredObjectDetails()));
        $this->assertSame([$this->contactB], $this->objectIds($this->request->getFilteredObjectList()));
    }

    public function testForeignAssociatedResourceIsDenied()
    {
        $this->useResource(Contact::class, 'contacts');
        $this->request->urlSegment = ['contacts', $this->contactB];
        $this->assertSame([], $this->request->getFilteredObjectDetails());
    }

    private function authorize(array $params, $key)
    {
        WebserviceRequest::$shopIDs = [];
        return $this->tester->invokeMethod($this->request, 'groupShopExists', [$params])
            && $this->tester->invokeMethod($this->request, 'shopExists', [$params])
            && $this->tester->invokeMethod($this->request, 'shopHasRight', [$key]);
    }

    private function useResource($class, $resource)
    {
        $this->request->resourceConfiguration = (new $class())->getWebserviceParameters();
        $this->request->urlSegment = [$resource];
        $this->request->urlFragments = [];
        $this->request->objects = [];
        $this->request->fieldsToDisplay = 'full';
    }

    private function saveXml($method, $xml)
    {
        $this->request->method = $method;
        $this->setProperty($this->request, '_inputXml', $xml);
        return $this->tester->invokeMethod($this->request, 'saveEntityFromXml', [$method === 'POST' ? 201 : 200]);
    }

    private function deleteIds(array $ids)
    {
        $this->request->urlFragments = ['id' => '['.implode(',', $ids).']'];
        $this->tester->invokeMethod($this->request, 'executeEntityDelete');
    }

    private function customerXml($id, $name, array $extra = [])
    {
        return $this->batchXml([$this->customerElement($id, $name, $extra)]);
    }

    private function customerElement($id, $name, array $extra = [])
    {
        $customer = $id ? new Customer($id) : null;
        $fields = [];
        if ($customer) {
            foreach (array_keys(Customer::$definition['fields']) as $field) {
                if (!in_array($field, ['id_shop', 'id_shop_group', 'date_add', 'date_upd']) && $customer->$field !== null) {
                    $fields[$field] = $customer->$field;
                }
            }
        }
        $fields = array_merge($fields, [
            'firstname' => $name,
            'lastname' => 'Authorization',
            'email' => $customer ? $customer->email : $this->tag.'-new@example.invalid',
            'passwd' => $customer ? $customer->passwd : 'Test-password-123',
            'active' => 1,
            'id_default_group' => (int)Configuration::get('PS_CUSTOMER_GROUP'),
        ]);
        if ($id) {
            $fields['id'] = $id;
            $fields['id_default_group'] = $customer->id_default_group;
        }
        $fields = array_merge($fields, $extra);
        $xml = '<customer>';
        foreach ($fields as $key => $value) {
            $xml .= '<'.$key.'>'.htmlspecialchars((string)$value, ENT_XML1, 'UTF-8').'</'.$key.'>';
        }
        return $xml.'</customer>';
    }

    private function batchXml(array $elements)
    {
        return '<prestashop>'.implode('', $elements).'</prestashop>';
    }

    private function customerRow($id)
    {
        return $this->database->getRow('SELECT * FROM `'._DB_PREFIX_.'customer` WHERE id_customer='.(int)$id);
    }

    private function customerCount()
    {
        return (int)$this->database->getValue('SELECT COUNT(*) FROM `'._DB_PREFIX_.'customer`');
    }

    private function objectIds(array $objects)
    {
        $ids = array_map(function ($object) { return (int)$object->id; }, $objects);
        sort($ids);
        return $ids;
    }

    private function enableCustomerSharing()
    {
        $this->assertTrue($this->database->update('shop_group', ['share_customer' => 1], 'id_shop_group='.(int)$this->groupA));
        Shop::cacheShops(true);
    }

    private function createGroup($name)
    {
        $this->assertTrue($this->database->insert('shop_group', [
            'name' => $this->tag.' '.$name,
            'share_customer' => 0, 'share_order' => 0, 'share_stock' => 0,
            'active' => 1, 'deleted' => 0,
        ]));
        return (int)$this->database->Insert_ID();
    }

    private function createShop($group, $name)
    {
        $base = $this->savedContext[0];
        $this->assertTrue($this->database->insert('shop', [
            'id_shop_group' => $group, 'name' => $this->tag.' '.$name,
            'id_theme' => $base->id_theme, 'id_category' => $base->id_category,
            'active' => 1, 'deleted' => 0,
        ]));
        $id = (int)$this->database->Insert_ID();
        $this->assertTrue($this->database->insert('shop_url', [
            'id_shop' => $id, 'domain' => 'localhost', 'domain_ssl' => 'localhost',
            'physical_uri' => '/', 'virtual_uri' => $this->tag.'-'.$id.'/',
            'main' => 1, 'active' => 1,
        ]));
        foreach (Language::getIDs(false) as $language) {
            $this->assertTrue($this->database->insert('lang_shop', ['id_lang' => $language, 'id_shop' => $id]));
        }
        return $id;
    }

    private function createCustomer($shop, $firstname)
    {
        $customer = new Customer();
        $customer->id_shop = $shop;
        $customer->id_shop_group = (int)Shop::getGroupFromShop($shop);
        $customer->firstname = $firstname;
        $customer->lastname = 'Authorization';
        $customer->email = $this->tag.'-'.strtolower($firstname).'@example.invalid';
        $customer->passwd = Tools::hash('Test-password-123');
        $customer->active = true;
        $this->assertTrue($customer->add());
        return (int)$customer->id;
    }

    private function createContact($shop)
    {
        $contact = new Contact();
        $contact->id_shop_list = [$shop];
        $contact->name = array_fill_keys(Language::getIDs(false), $this->tag);
        $contact->email = $this->tag.'@example.invalid';
        $contact->active = true;
        $contact->send_confirm = false;
        $this->assertTrue($contact->add());
        return (int)$contact->id;
    }

    private function createKey(array $shops)
    {
        $key = new WebserviceKey();
        $key->key = bin2hex(random_bytes(16));
        $key->description = $this->tag;
        $key->class_name = 'WebserviceRequest';
        $key->active = true;
        $key->is_module = false;
        $key->module_name = '';
        $key->context_employee_id = 0;
        $key->image_extension = '';
        $key->id_shop_list = array_values($shops);
        $this->assertTrue($key->add());
        return $key->key;
    }

    private function setProperty($target, $name, $value)
    {
        $property = (new ReflectionClass($target))->getProperty($name);
        $property->setAccessible(true);
        $property->setValue(is_object($target) ? $target : null, $value);
    }
}

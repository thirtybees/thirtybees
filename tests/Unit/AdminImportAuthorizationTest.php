<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;

class AdminImportAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        $_GET = [];
        $_POST = [];
    }

    /**
     * @return array[]
     */
    public static function importPermissionProvider()
    {
        return [
            'missing employee' => [null, true, false],
            'expired employee session' => [false, true, false],
            'missing profile permission' => [true, false, false],
            'authorized employee' => [true, true, true],
        ];
    }

    /**
     * @dataProvider importPermissionProvider
     *
     * @param bool|null $loggedIn
     * @param bool $viewPermission
     * @param bool $expected
     *
     * @return void
     */
    public function testImportPermissionRequiresLoggedInEmployeeWithViewAccess($loggedIn, $viewPermission, $expected)
    {
        $controller = new TestableAdminImportController();
        $controller->setAuthorizationState($loggedIn, $viewPermission);

        $this->assertSame($expected, $controller->hasImportPermissionForTest());
    }

    /**
     * @return void
     */
    public function testUnauthorizedPostProcessStopsBeforeImportHandling()
    {
        $controller = new TestableAdminImportController();
        $controller->setAuthorizationState(true, false);

        $this->assertFalse($controller->postProcess());
        $this->assertContains('You do not have permission to import data.', $controller->errors);
    }

    /**
     * @return void
     */
    public function testUnauthorizedAjaxUploadStopsBeforeReadingTheFile()
    {
        $controller = new TestableAdminImportController();
        $controller->setAuthorizationState(true, false);

        try {
            $controller->ajaxProcessuploadCsv();
            $this->fail('The unauthorized upload request was not rejected.');
        } catch (RuntimeException $e) {
            $response = json_decode($e->getMessage(), true);
            $this->assertSame('You do not have permission to import data.', $response['error']);
        }
    }

    /**
     * @return void
     */
    public function testUnauthorizedAjaxImportStopsBeforeImporting()
    {
        $controller = new TestableAdminImportController();
        $controller->setAuthorizationState(true, false);

        try {
            $controller->ajaxProcessImport();
            $this->fail('The unauthorized import request was not rejected.');
        } catch (RuntimeException $e) {
            $response = json_decode($e->getMessage(), true);
            $this->assertSame(
                ['You do not have permission to import data.'],
                $response['errors']
            );
        }
    }

    /**
     * @return void
     */
    public function testUnauthorizedDirectImportStopsAtTheSharedSink()
    {
        $controller = new TestableAdminImportController();
        $controller->setAuthorizationState(true, false);

        $controller->importByGroups();

        $this->assertContains('You do not have permission to import data.', $controller->errors);
    }

    /**
     * @return void
     */
    public function testNonSuperAdminCannotRequestTableTruncation()
    {
        $_POST = [
            'filename' => 'import.csv',
            'truncate' => '1',
        ];
        $controller = new TestableAdminImportController();
        $controller->setAuthorizationState(true, true, false);

        $controller->importByGroups();

        $this->assertFalse($controller->wasTruncated());
        $this->assertContains('You do not have permission to truncate data.', $controller->errors);
    }

    /**
     * @return void
     */
    public function testSuperAdminCanReachTableTruncation()
    {
        $_POST = [
            'filename' => 'import.csv',
            'truncate' => '1',
        ];
        $controller = new TestableAdminImportController();
        $controller->setAuthorizationState(true, true, true);

        try {
            $controller->importByGroups();
            $this->fail('The authorized truncate path was not reached.');
        } catch (RuntimeException $e) {
            $this->assertSame('truncate reached', $e->getMessage());
            $this->assertTrue($controller->wasTruncated());
        }
    }
}

class TestableAdminImportController extends \AdminImportControllerCore
{
    /** @var bool */
    private $viewPermission = false;

    /** @var bool */
    private $truncated = false;

    public function __construct()
    {
        $this->context = new \stdClass();
    }

    /**
     * @param bool|null $loggedIn
     * @param bool $viewPermission
     * @param bool $superAdmin
     *
     * @return void
     */
    public function setAuthorizationState($loggedIn, $viewPermission, $superAdmin = false)
    {
        if ($loggedIn === null) {
            unset($this->context->employee);
        } else {
            $this->context->employee = new TestImportEmployee($loggedIn, $superAdmin);
        }
        $this->viewPermission = $viewPermission;
        $this->truncated = false;
        $this->errors = [];
    }

    /**
     * @return bool
     */
    public function hasImportPermissionForTest()
    {
        return $this->hasImportPermission();
    }

    /**
     * @return bool
     */
    public function wasTruncated()
    {
        return $this->truncated;
    }

    /**
     * @return bool
     */
    protected function hasViewPermission()
    {
        return $this->viewPermission;
    }

    /**
     * @param string $string
     * @param string|null $class
     * @param bool $addslashes
     * @param bool $htmlentities
     *
     * @return string
     */
    protected function l($string, $class = null, $addslashes = false, $htmlentities = true)
    {
        return $string;
    }

    /**
     * @param string|null $value
     * @param string|null $controller
     * @param string|null $method
     *
     * @return void
     */
    protected function ajaxDie($value = null, $controller = null, $method = null)
    {
        throw new RuntimeException((string) $value);
    }

    /**
     * @return string
     */
    protected function getSelectedEntity()
    {
        return static::ENTITY_TYPE_CATEGORIES;
    }

    /**
     * @param string $entityType
     *
     * @return void
     */
    protected function truncateTables($entityType)
    {
        $this->truncated = true;

        throw new RuntimeException('truncate reached');
    }
}

class TestImportEmployee
{
    /** @var bool */
    private $loggedIn;

    /** @var bool */
    private $superAdmin;

    /**
     * @param bool $loggedIn
     * @param bool $superAdmin
     */
    public function __construct($loggedIn, $superAdmin)
    {
        $this->loggedIn = $loggedIn;
        $this->superAdmin = $superAdmin;
    }

    /**
     * @return bool
     */
    public function isLoggedBack()
    {
        return $this->loggedIn;
    }

    /**
     * @return bool
     */
    public function isSuperAdmin()
    {
        return $this->superAdmin;
    }
}

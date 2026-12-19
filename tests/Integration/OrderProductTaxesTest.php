<?php

namespace Tests\Integration;

use CartRule;
use Codeception\Test\Unit;
use Db;
use Order;
use OrderCartRule;
use OrderDetail;
use PrestaShopException;
use Tax;
use Tests\Support\UnitTester;

/**
 * Tax breakdown of orders with a discount on a specific product
 */
class OrderProductTaxesTest extends Unit
{
    const PRODUCT = 1;
    const OTHER_PRODUCT = 2;

    // 10.00 tax included at 21% VAT
    const DISCOUNT = 8.264463;

    /**
     * @var UnitTester
     */
    protected UnitTester $tester;

    /**
     * @var \ObjectModel[]
     */
    protected array $created = [];

    public function _after()
    {
        foreach (array_reverse($this->created) as $object) {
            if ($object instanceof OrderDetail) {
                Db::getInstance()->delete('order_detail_tax', '`id_order_detail` = '.(int) $object->id);
            }
            $object->delete();
        }
        $this->created = [];
    }

    /**
     * @return array
     */
    public function orderProvider()
    {
        // order lines as [product id, unit price tax excl, quantity], discounts on PRODUCT
        return [
            'quantity 1'               => [[[self::PRODUCT, 16.5, 1]], [self::DISCOUNT]],
            'quantity 2'               => [[[self::PRODUCT, 16.5, 2]], [self::DISCOUNT]],
            'several lines'            => [[[self::PRODUCT, 16.5, 2], [self::PRODUCT, 20.0, 3]], [self::DISCOUNT]],
            'other product in order'   => [[[self::PRODUCT, 16.5, 2], [self::OTHER_PRODUCT, 10.0, 4]], [self::DISCOUNT]],
            'two vouchers on product'  => [[[self::PRODUCT, 16.5, 2]], [self::DISCOUNT, 5.0]],
        ];
    }

    /**
     * @dataProvider orderProvider
     *
     * @throws PrestaShopException
     */
    public function testTaxBaseEqualsProductsMinusDiscount(array $lines, array $discounts)
    {
        $order = $this->createOrder($lines, $discounts);

        $rows = $order->getProductTaxesDetails();

        $expectedBase = $order->total_products - array_sum($discounts);
        $this->assertEqualsWithDelta($expectedBase, array_sum(array_column($rows, 'total_tax_base')), 0.00001);
        $this->assertEqualsWithDelta($expectedBase * 0.21, array_sum(array_column($rows, 'total_amount')), 0.00001);

        // lines of other products keep their full price
        foreach ($rows as $key => $row) {
            if ($lines[$key][0] === self::OTHER_PRODUCT) {
                $this->assertEqualsWithDelta($lines[$key][1] * $lines[$key][2], $row['total_tax_base'], 0.00001);
            }
        }
    }

    /**
     * A credit slip passes a subset of the lines, with the refunded quantity
     *
     * @throws PrestaShopException
     */
    public function testPartialQuantityGetsItsShareOfTheDiscount()
    {
        $order = $this->createOrder([[self::PRODUCT, 16.5, 2], [self::PRODUCT, 20.0, 3]], [self::DISCOUNT]);
        $line = $order->getOrderDetailList()[0];
        $line['product_quantity'] = 1;

        $rows = $order->getProductTaxesDetails([$line]);

        $share = self::DISCOUNT * 16.5 / 93.0;
        $this->assertEqualsWithDelta(16.5 - $share, $rows[0]['total_tax_base'], 0.00001);
    }

    /**
     * @throws PrestaShopException
     */
    protected function createOrder(array $lines, array $discounts): Order
    {
        $tax = new Tax();
        $tax->name = [1 => 'VAT 21%'];
        $tax->rate = 21;
        $this->create($tax);

        $total = 0;
        foreach ($lines as $line) {
            $total += $line[1] * $line[2];
        }

        $order = new Order();
        foreach (['id_carrier', 'id_lang', 'id_customer', 'id_cart', 'id_currency', 'id_address_delivery', 'id_address_invoice', 'id_shop', 'id_shop_group'] as $field) {
            $order->{$field} = 1;
        }
        $order->secure_key = md5('test');
        $order->payment = 'Test';
        $order->module = 'bankwire';
        $order->conversion_rate = 1;
        $order->total_products = $total;
        $order->total_products_wt = $total * 1.21;
        $order->total_discounts_tax_excl = array_sum($discounts);
        $order->total_paid = ($total - array_sum($discounts)) * 1.21;
        $order->total_paid_tax_incl = $order->total_paid;
        $order->total_paid_real = 0;
        $this->create($order);

        foreach ($lines as $key => [$idProduct, $price, $quantity]) {
            $detail = new OrderDetail();
            $detail->id_order = $order->id;
            $detail->id_shop = 1;
            $detail->id_warehouse = 0;
            $detail->product_id = $idProduct;
            $detail->product_attribute_id = $key + 1;
            $detail->product_name = 'Test product';
            $detail->product_quantity = $quantity;
            $detail->product_price = $price;
            $detail->unit_price_tax_excl = $price;
            $detail->unit_price_tax_incl = $price * 1.21;
            $this->create($detail);

            Db::getInstance()->insert('order_detail_tax', [
                'id_order_detail' => (int) $detail->id,
                'id_tax'          => (int) $tax->id,
                'unit_amount'     => $price * 0.21,
                'total_amount'    => $price * 0.21 * $quantity,
            ]);
        }

        foreach ($discounts as $discount) {
            $cartRule = new CartRule();
            $cartRule->name = [1 => 'Product voucher'];
            $cartRule->date_from = '2000-01-01 00:00:00';
            $cartRule->date_to = '2099-01-01 00:00:00';
            $cartRule->reduction_amount = $discount;
            $cartRule->reduction_product = self::PRODUCT;
            $this->create($cartRule);

            $orderCartRule = new OrderCartRule();
            $orderCartRule->id_order = $order->id;
            $orderCartRule->id_cart_rule = $cartRule->id;
            $orderCartRule->name = 'Product voucher';
            $orderCartRule->value = $discount * 1.21;
            $orderCartRule->value_tax_excl = $discount;
            $this->create($orderCartRule);
        }

        return $order;
    }

    /**
     * @param \ObjectModel $object
     *
     * @throws PrestaShopException
     */
    protected function create($object): void
    {
        $this->assertTrue((bool) $object->add());
        $this->created[] = $object;
    }
}

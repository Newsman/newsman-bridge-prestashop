<?php

declare(strict_types=1);

namespace Newsman\Bridge\PrestaShop\Tests;

use Newsman\Bridge\PrestaShop\Mapper\OrderMapper;
use Newsman\Bridge\PrestaShop\Mapper\SubscriberMapper;
use Newsman\Sdk\Exception\InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The mappers against a stand-in with the properties and methods of PrestaShop's Order they use.
 */
final class MapperTest extends TestCase
{
    protected function setUp(): void
    {
        \Configuration::$shop = [];
        \Configuration::$group = [];
        \Configuration::$global = ['PS_OS_PAYMENT' => '2', 'PS_OS_SHIPPING' => '4', 'PS_LANG_DEFAULT' => '1'];
        \NewsmanTestObjectModel::$rows = [
            \Address::class => [5 => ['phone' => '', 'phone_mobile' => '0723123456']],
            \Currency::class => [2 => ['iso_code' => 'RON']],
            \CartRule::class => [9 => ['code' => 'WELCOME'], 10 => ['code' => '']],
            \OrderState::class => [14 => ['name' => [1 => 'Waiting for the courier']]],
        ];
    }

    private static function order(int $state = 2): object
    {
        return new class ($state) {
            public int $id = 1042;

            public int $id_address_invoice = 5;

            public int $id_currency = 2;

            public int $current_state;

            public string $total_shipping_tax_incl = '15.000000';

            public string $total_discounts_tax_incl = '10.000000';

            public string $total_paid_tax_incl = '99.970000';

            public string $date_add = '2026-12-06 14:30:00';

            public function __construct(int $state)
            {
                $this->current_state = $state;
            }

            public function getCustomer(): object
            {
                $customer = new \stdClass();
                $customer->email = 'john@x.ro';
                $customer->firstname = 'John';
                $customer->lastname = 'Doe';

                return $customer;
            }

            /**
             * @return array<int, array<string, mixed>>
             */
            public function getOrderDetailList(): array
            {
                return [
                    ['product_id' => '23', 'product_quantity' => '3', 'unit_price_tax_incl' => '24.990000'],
                    ['product_id' => '40', 'product_quantity' => '1', 'unit_price_tax_incl' => '20.000000'],
                ];
            }

            /**
             * @return array<int, array<string, mixed>>
             */
            public function getCartRules(): array
            {
                return [['id_cart_rule' => '9', 'name' => 'Welcome'], ['id_cart_rule' => '10', 'name' => 'Automatic']];
            }
        };
    }

    public function testAnOrderIsCopiedWithItsProductsAndAmounts(): void
    {
        self::assertSame([
            'order_no' => '1042',
            'email' => 'john@x.ro',
            'firstname' => 'John',
            'lastname' => 'Doe',
            'phone' => '0723123456',
            'discount' => 10.0,
            'discount_code' => 'WELCOME',
            'status' => 'payment',
            'created_at' => '2026-12-06 14:30:00',
            'shipping' => 15.0,
            'fees' => 0,
            'total' => 99.97,
            'currency' => 'RON',
            'products' => [
                ['id' => '23', 'quantity' => 3, 'price' => 24.99, 'variation_code' => ''],
                ['id' => '40', 'quantity' => 1, 'price' => 20.0, 'variation_code' => ''],
            ],
        ], (new OrderMapper())->toOrder(self::order())->toArray());
    }

    public function testAStateTheShopAddedIsSentAsItsName(): void
    {
        self::assertSame('shipped', (new OrderMapper())->toOrder(self::order(4))->toDetails()['status']);
        self::assertSame('waiting_for_the_courier', (new OrderMapper())->toOrder(self::order(14))->toDetails()['status']);
        self::assertSame('status_77', (new OrderMapper())->toOrder(self::order(77))->toDetails()['status']);
    }

    public function testSomethingThatIsNotAnOrderIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OrderMapper())->toOrder(new \stdClass());
    }

    public function testACustomerAnOrderOrARowAsASubscriber(): void
    {
        $mapper = new SubscriberMapper();
        $customer = new \stdClass();
        $customer->email = ' ana@x.ro ';
        $customer->firstname = 'Ana';
        $customer->lastname = 'Pop';

        self::assertSame(['email' => 'ana@x.ro', 'firstname' => 'Ana', 'lastname' => 'Pop'], $mapper->toSubscriber($customer));
        self::assertSame(['email' => 'john@x.ro', 'firstname' => 'John', 'lastname' => 'Doe'], $mapper->toSubscriber(self::order()));
        self::assertSame(['email' => 'row@x.ro', 'firstname' => '', 'lastname' => ''], $mapper->toSubscriber(['email' => 'row@x.ro']));
    }

    public function testAPersonWithoutAnEmailIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SubscriberMapper())->toSubscriber(['firstname' => 'Ana']);
    }
}

<?php

declare(strict_types=1);

namespace Newsman\Bridge\PrestaShop\Mapper;

use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Remarketing\Order;

/**
 * Turns a PrestaShop order into the order object of the SDK:
 *
 *     $order = (new OrderMapper())->toOrder(new \Order($orderId));
 *     (new OrderSync($client))->saveOrder($listId, $order);
 *
 * What is copied: the order id, the email and names of the customer, the phone of the
 * invoice address, one product per order line (product id, quantity, unit price with tax),
 * shipping and discounts with tax, the codes of the cart rules used, the total paid with the
 * currency of the order, the status and the date. The same on PrestaShop 8 and 9.
 */
final class OrderMapper
{
    /**
     * The states PrestaShop itself knows (the PS_OS_* configuration values) and the word sent
     * for each. A state the shop added is sent as its name in the default language, in
     * lower case with underscores.
     */
    private const STATUS_WORDS = [
        'PS_OS_CHEQUE' => 'cheque',
        'PS_OS_BANKWIRE' => 'cheque',
        'PS_OS_OUTOFSTOCK_UNPAID' => 'cheque',
        'PS_OS_COD_VALIDATION' => 'cheque',
        'PS_OS_PAYMENT' => 'payment',
        'PS_OS_OUTOFSTOCK_PAID' => 'payment',
        'PS_OS_PREPARATION' => 'preparation',
        'PS_OS_SHIPPING' => 'shipped',
        'PS_OS_DELIVERED' => 'delivered',
        'PS_OS_CANCELED' => 'order_canceled',
        'PS_OS_REFUND' => 'refund',
        'PS_OS_ERROR' => 'payment_error',
    ];

    /**
     * @param object $order An Order of PrestaShop (the object model)
     *
     * @throws InvalidArgumentException When the object is not a saved PrestaShop order
     */
    public function toOrder(object $order): Order
    {
        if (!method_exists($order, 'getOrderDetailList') || !method_exists($order, 'getCustomer') || empty($order->id)) {
            throw new InvalidArgumentException(sprintf('A saved PrestaShop order (Order) is needed, %s given.', get_class($order)));
        }

        $customer = $order->getCustomer();
        $mapped = Order::create((string) $order->id)
            ->customer(
                is_object($customer) ? (string) ($customer->email ?? '') : '',
                is_object($customer) ? (string) ($customer->firstname ?? '') : '',
                is_object($customer) ? (string) ($customer->lastname ?? '') : '',
                $this->phone($order)
            )
            ->shipping(round((float) ($order->total_shipping_tax_incl ?? 0), 2))
            ->total(round((float) ($order->total_paid_tax_incl ?? 0), 2), $this->currency($order));

        $discount = abs((float) ($order->total_discounts_tax_incl ?? 0));
        $codes = $this->discountCodes($order);
        if ($discount > 0 || [] !== $codes) {
            $mapped->discount(round($discount, 2), [] === $codes ? null : implode(',', $codes));
        }
        $status = $this->status($order);
        if ('' !== $status) {
            $mapped->status($status);
        }
        if ('' !== (string) ($order->date_add ?? '')) {
            $mapped->createdAt((string) $order->date_add);
        }

        // The order lines as they are stored. Order::getProducts() is not used: it needs the
        // currency of the page context, which a cron job or a console command does not have.
        foreach ((array) $order->getOrderDetailList() as $line) {
            $quantity = (int) ($line['product_quantity'] ?? 0);
            if ($quantity <= 0 || !isset($line['product_id'])) {
                continue;
            }
            $mapped->addProduct((string) $line['product_id'], $quantity, round((float) ($line['unit_price_tax_incl'] ?? 0), 2));
        }

        return $mapped;
    }

    private function phone(object $order): string
    {
        $addressId = (int) ($order->id_address_invoice ?? 0);
        if ($addressId <= 0 || !class_exists('Address')) {
            return '';
        }
        $address = new \Address($addressId);
        $phone = trim((string) ($address->phone ?? ''));

        return '' !== $phone ? $phone : trim((string) ($address->phone_mobile ?? ''));
    }

    private function currency(object $order): string
    {
        $currencyId = (int) ($order->id_currency ?? 0);
        if ($currencyId <= 0 || !class_exists('Currency')) {
            return '';
        }

        return (string) ((new \Currency($currencyId))->iso_code ?? '');
    }

    /**
     * @return array<int, string>
     */
    private function discountCodes(object $order): array
    {
        if (!method_exists($order, 'getCartRules') || !class_exists('CartRule')) {
            return [];
        }
        $codes = [];
        foreach ((array) $order->getCartRules() as $rule) {
            $ruleId = (int) ($rule['id_cart_rule'] ?? 0);
            $code = $ruleId > 0 ? trim((string) ((new \CartRule($ruleId))->code ?? '')) : '';
            if ('' !== $code) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    private function status(object $order): string
    {
        $stateId = (int) ($order->current_state ?? 0);
        if ($stateId <= 0) {
            return '';
        }
        if (class_exists('Configuration')) {
            foreach (self::STATUS_WORDS as $key => $word) {
                if ((int) \Configuration::get($key) === $stateId) {
                    return $word;
                }
            }
        }

        $name = '';
        if (class_exists('OrderState')) {
            $state = new \OrderState($stateId, class_exists('Configuration') ? (int) \Configuration::get('PS_LANG_DEFAULT') : null);
            $name = is_array($state->name) ? (string) reset($state->name) : (string) $state->name;
        }
        $lower = function_exists('mb_strtolower') ? mb_strtolower($name) : strtolower($name);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', $lower), '_');

        return '' !== $slug ? $slug : 'status_' . $stateId;
    }
}

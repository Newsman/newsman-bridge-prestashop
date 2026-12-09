<?php

declare(strict_types=1);

namespace Newsman\Bridge\PrestaShop\Mapper;

use Newsman\Sdk\Exception\InvalidArgumentException;

/**
 * Turns a person of the shop into the subscriber the SDK sends: the array
 * Helper\SubscriberImporter takes, also the values of subscriber.saveSubscribe.
 *
 *     $rows[] = (new SubscriberMapper())->toSubscriber(new \Customer($customerId));
 *     $rows[] = (new SubscriberMapper())->toSubscriber($order);   // the customer of an order
 *     $rows[] = (new SubscriberMapper())->toSubscriber($row);     // a row of the customer table
 *
 * Only the email and the names are copied. Add properties yourself.
 */
final class SubscriberMapper
{
    /**
     * @param object|array<string, mixed> $source A Customer, an Order, or a row with email, firstname, lastname
     *
     * @return array{email: string, firstname: string, lastname: string}
     *
     * @throws InvalidArgumentException When there is no email
     */
    public function toSubscriber($source): array
    {
        if (is_object($source) && method_exists($source, 'getCustomer')) {
            $source = $source->getCustomer();
        }
        if (is_object($source)) {
            $source = ['email' => $source->email ?? '', 'firstname' => $source->firstname ?? '', 'lastname' => $source->lastname ?? ''];
        }
        if (!is_array($source)) {
            throw new InvalidArgumentException('A Customer, an Order or a customer row is needed.');
        }

        $email = trim((string) ($source['email'] ?? ''));
        if ('' === $email) {
            throw new InvalidArgumentException('The person has no email address.');
        }

        return [
            'email' => $email,
            'firstname' => trim((string) ($source['firstname'] ?? '')),
            'lastname' => trim((string) ($source['lastname'] ?? '')),
        ];
    }
}

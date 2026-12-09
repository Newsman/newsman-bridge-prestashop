<?php

declare(strict_types=1);

namespace Newsman\Bridge\PrestaShop;

use Newsman\Sdk\Client;
use Newsman\Sdk\ClientProviderInterface;
use Newsman\Sdk\Config;
use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Http\TransportInterface;

/**
 * Gives the NewsMAN API client of a shop, built from the configuration values of a PrestaShop
 * module (the Configuration class, so multistore works).
 *
 *     $provider = new \Newsman\Bridge\PrestaShop\ClientProvider('MYMODULE_NEWSMAN_USER_ID', 'MYMODULE_NEWSMAN_API_KEY');
 *     $lists = $provider->get()->list()->all();
 */
final class ClientProvider implements ClientProviderInterface
{
    private string $userIdKey;

    private string $apiKeyKey;

    private string $userAgentSuffix;

    private ?object $logger;

    private ?TransportInterface $transport;

    /** @var array<string, Client> */
    private array $clients = [];

    /**
     * @param string      $userIdKey       The configuration key that holds the NewsMAN user id
     * @param string      $apiKeyKey       The configuration key that holds the NewsMAN API key
     * @param string      $userAgentSuffix Names your module in the calls, for example "my-module/1.2.0"
     * @param object|null $logger          A PSR-3 logger, or any object with a log($level, $message,
     *                                     array $context) method, for example a PrestaShopLogAdapter
     */
    public function __construct(
        string $userIdKey,
        string $apiKeyKey,
        string $userAgentSuffix = 'prestashop',
        ?object $logger = null,
        ?TransportInterface $transport = null
    ) {
        $this->userIdKey = $userIdKey;
        $this->apiKeyKey = $apiKeyKey;
        $this->userAgentSuffix = $userAgentSuffix;
        $this->logger = $logger;
        $this->transport = $transport;
    }

    /**
     * Whether the shop has both the user id and the API key.
     *
     * @param int|null $shopId Null for the shop of the current context
     */
    public function isConfigured($shopId = null): bool
    {
        $shopId = self::shopId($shopId);

        return '' !== $this->value($this->userIdKey, $shopId) && '' !== $this->value($this->apiKeyKey, $shopId);
    }

    /**
     * @param int|null $shopId Null for the shop of the current context. With a shop id the value
     *                         of that shop is read, then the one of its shop group, then the
     *                         global one, as PrestaShop does.
     *
     * @throws InvalidArgumentException When the shop has no NewsMAN credentials, or they are malformed.
     *                                  It is a NewsmanException, so one catch covers it and the API errors.
     */
    public function get($shopId = null): Client
    {
        $shopId = self::shopId($shopId);
        $userId = $this->value($this->userIdKey, $shopId);
        $apiKey = $this->value($this->apiKeyKey, $shopId);
        if ('' === $userId || '' === $apiKey) {
            throw new InvalidArgumentException('NewsMAN is not configured for this shop.');
        }

        // Shops that share an account share a client.
        $cacheKey = hash('sha256', $userId . '-' . $apiKey);
        if (!isset($this->clients[$cacheKey])) {
            $this->clients[$cacheKey] = new Client(
                Config::fromCredentials($userId, $apiKey)->withUserAgentSuffix($this->userAgentSuffix),
                $this->transport,
                $this->logger
            );
        }

        return $this->clients[$cacheKey];
    }

    /**
     * @param mixed $shopId
     */
    private static function shopId($shopId): ?int
    {
        if (null === $shopId || is_int($shopId)) {
            return $shopId;
        }
        if (is_string($shopId) && ctype_digit($shopId)) {
            return (int) $shopId;
        }

        throw new InvalidArgumentException('The shop must be given as a shop id (a whole number), or null for the shop of the context.');
    }

    private function value(string $key, ?int $shopId): string
    {
        if (null === $shopId) {
            $value = \Configuration::get($key);
        } else {
            // Without the group PrestaShop would fall back to the group of the current context.
            $groupId = \Shop::getGroupFromShop($shopId);
            $value = \Configuration::get($key, null, false === $groupId ? null : (int) $groupId, $shopId);
        }

        return is_scalar($value) && false !== $value ? trim((string) $value) : '';
    }
}

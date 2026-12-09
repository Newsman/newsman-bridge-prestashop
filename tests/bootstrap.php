<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

/*
 * Stand-ins for the PrestaShop classes the bridge calls, with the signatures of the real ones.
 * A test fills Configuration::$shop / $group / $global and reads PrestaShopLogger::$entries.
 */

final class Configuration
{
    /** @var array<int, array<string, string>> Values by shop id */
    public static array $shop = [];

    /** @var array<int, array<string, string>> Values by shop group id */
    public static array $group = [];

    /** @var array<string, string> */
    public static array $global = [];

    public static int $contextShop = 1;

    public static int $contextGroup = 1;

    /**
     * @param mixed $default
     *
     * @return mixed
     */
    public static function get(string $key, ?int $idLang = null, ?int $idShopGroup = null, ?int $idShop = null, $default = false)
    {
        $idShop = $idShop ?? self::$contextShop;
        $idShopGroup = $idShopGroup ?? self::$contextGroup;

        return self::$shop[$idShop][$key] ?? self::$group[$idShopGroup][$key] ?? self::$global[$key] ?? $default;
    }
}

final class Shop
{
    /** @var array<int, int> Shop id => shop group id */
    public static array $groups = [1 => 1, 2 => 1, 3 => 2];

    /**
     * @return int|false
     */
    public static function getGroupFromShop(int $shopId, bool $asId = true)
    {
        return self::$groups[$shopId] ?? false;
    }
}

final class PrestaShopLogger
{
    /** @var list<array{message: string, severity: int, objectType: ?string, allowDuplicate: bool}> */
    public static array $entries = [];

    public static function addLog(string $message, int $severity = 1, ?int $errorCode = null, ?string $objectType = null, ?int $objectId = null, bool $allowDuplicate = false, ?int $idEmployee = null): bool
    {
        self::$entries[] = ['message' => $message, 'severity' => $severity, 'objectType' => $objectType, 'allowDuplicate' => $allowDuplicate];

        return true;
    }
}

/*
 * Stand-ins for the object models the mappers load by id. A test fills their static $rows.
 */
abstract class NewsmanTestObjectModel
{
    /** @var array<string, array<int, array<string, mixed>>> Rows by class name, then by id */
    public static array $rows = [];

    public int $id;

    public function __construct(?int $id = null, ?int $idLang = null)
    {
        $this->id = (int) $id;
        foreach (self::$rows[static::class][(int) $id] ?? [] as $name => $value) {
            $this->{$name} = $value;
        }
    }
}

#[AllowDynamicProperties]
final class Address extends NewsmanTestObjectModel
{
    public string $phone = '';

    public string $phone_mobile = '';
}

#[AllowDynamicProperties]
final class Currency extends NewsmanTestObjectModel
{
    public string $iso_code = '';
}

#[AllowDynamicProperties]
final class CartRule extends NewsmanTestObjectModel
{
    public string $code = '';
}

#[AllowDynamicProperties]
final class OrderState extends NewsmanTestObjectModel
{
    /** @var string|array<int, string> */
    public $name = '';
}

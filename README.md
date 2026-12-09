# NewsMAN PHP SDK in PrestaShop

For authors of PrestaShop modules that call NewsMAN. One package for PrestaShop 8 and
PrestaShop 9. Two things:

1. `Newsman\Bridge\PrestaShop\ClientProvider`: the API client of a shop, built from the configuration
   values your module saves. Multistore works: each shop can have its own NewsMAN account.
2. `Newsman\Bridge\PrestaShop\PrestaShopLogAdapter`: the failed calls of the client, written to
   Advanced Parameters > Logs.

```sh
composer require newsman/newsman-sdk-php newsman/newsman-bridge-prestashop
```

Ship `vendor/` inside your module and load `vendor/autoload.php` in the main file of the
module, as PrestaShop modules do.

```php
use Newsman\Bridge\PrestaShop\ClientProvider;
use Newsman\Bridge\PrestaShop\PrestaShopLogAdapter;
use Newsman\Sdk\Exception\NewsmanException;

$provider = new ClientProvider(
    'MYMODULE_NEWSMAN_USER_ID',             // the configuration keys of your module
    'MYMODULE_NEWSMAN_API_KEY',
    'my-module/1.2.0',
    new PrestaShopLogAdapter()
);

try {
    $provider->get()->subscriber()->saveSubscribe($listId, $email, $firstname, $lastname, $ip, null);
} catch (NewsmanException $exception) {
    // Never let a NewsMAN outage, or a shop that is not configured, break the checkout.
}
```

- `get()` gives the client of the shop of the current context. `get(2)` gives the client of
  shop 2, whatever the context is: the value of that shop, then of its shop group, then the
  global one, as PrestaShop reads a configuration value. A shop id that does not exist gets the
  global value.
- `isConfigured()` / `isConfigured(2)` tell whether the shop has both values, without a call
  to NewsMAN.
- `PrestaShopLogAdapter` writes failed calls only (severity 2 for an error answered by NewsMAN,
  3 when NewsMAN could not be reached). The logs are a database table and PrestaShop can email
  the shop owner from a severity on, so pass `'debug'` (every call) only while you look for a
  problem. The API key and the parameters of a call are never logged.

Tested with PrestaShop 8.2.8 (PHP 8.1) and 9.1.5 (PHP 8.2 and 8.4), multistore on.

## Dependency injection

Define the provider as a service of your module and let the container hand it out.
`resources/services.example.yml` of this package is a file to copy: the same definitions work
on PrestaShop 8 and on PrestaShop 9.

```yaml
# config/common.yml of your module
services:
  _defaults:
    public: true
    autowire: true
    bind: { Newsman\Sdk\ClientProviderInterface: '@mymodule.newsman' }

  mymodule.newsman.logger:
    class: Newsman\Bridge\PrestaShop\PrestaShopLogAdapter

  mymodule.newsman:
    class: Newsman\Bridge\PrestaShop\ClientProvider
    arguments: ['MYMODULE_NEWSMAN_USER_ID', 'MYMODULE_NEWSMAN_API_KEY', 'my-module/1.2.0', '@mymodule.newsman.logger']

  # A class of your module: its constructor asks for Newsman\Sdk\ClientProviderInterface.
  MyModule\Service\NewsletterSync: ~
```

```yaml
# config/services.yml (back office)          # config/front/services.yml (front office)
imports:                                     imports:
  - { resource: ./common.yml }                 - { resource: ../common.yml }
```

```php
// In the module class, a hook or a front controller
$provider = $this->get('mymodule.newsman');

// In a class of your module
public function __construct(\Newsman\Sdk\ClientProviderInterface $newsman) {}
```

- **Name the services after your module.** Service ids are shared by every module of the shop.
  For the same reason bind the interface inside your file (`bind`), do not define a service or
  an alias with the id `Newsman\Sdk\ClientProviderInterface`: a second module doing the same
  would replace yours.
- **`public: true`** is needed for `$this->get()`; services are private by default.
- **`bind` needs a user**: a binding that no service of the file uses is an error when the
  container is built. Add it together with the first class that asks for the interface.
- **No container, no service**: `$module->get()` gives `false` (PrestaShop 8) or `null`
  (PrestaShop 9) when no controller is running, for example in a cron script that only
  includes `config/config.inc.php`. Build the provider with `new` there; it needs nothing from
  the container.
- In the Symfony part of a module a PSR-3 logger (`@logger`) can be passed instead of the
  adapter.

### PrestaShop 8 and PrestaShop 9

The provider and the service definitions above are the same on both. What differs around them:

|                                   | PrestaShop 8                                         | PrestaShop 9                                            |
|-----------------------------------|------------------------------------------------------|---------------------------------------------------------|
| Symfony, PHP                      | 4.4, PHP 7.2 to 8.1                                  | 6.4, PHP 8.1 to 8.4                                     |
| `config/services.yml`             | Back office (Symfony container)                      | Every Symfony kernel: back office, front                |
| `config/admin/services.yml`       | Back office too                                      | Back office only                                        |
| `config/front/services.yml`       | Front office (a light container)                     | Front office                                            |
| Modules whose files are read      | Active modules                                       | Installed modules                                       |
| Back office controllers           | Extend `FrameworkBundleAdminController`, fetch with `$this->get('mymodule.newsman')` | Extend `PrestaShopAdminController`; services arrive as constructor or action arguments (`#[Autowire(service: 'mymodule.newsman')]`) |
| Security and routing metadata     | Annotations (`@AdminSecurity`)                       | PHP attributes (`#[AdminSecurity]`)                     |
| `$module->get()` without a controller | `false`                                          | `null`                                                  |

On both, PrestaShop loads `modules/<module>/vendor/autoload.php` by itself before it builds a
container, so the classes of the SDK are known there without a `require` in your module.

The provider and an autowired class can be read from the front-office container and from the
back-office Symfony container, and through `$module->get()`. The example file is also loaded
and compiled by the tests of this package.

## Good to know

- **Two modules that ship the SDK**: PrestaShop loads the `vendor/autoload.php` of every module
  into one PHP process, so the first copy of the SDK that is loaded wins. If you distribute
  your module, prefix your copy with [PHP-Scoper](https://github.com/humbug/php-scoper); the
  recipe of the WordPress bridge (`newsman/newsman-bridge-wordpress`, `scoper.inc.php.dist`) shows
  how.
- **Ship `vendor/` without development packages** (`composer install --no-dev`). Because every
  module's autoloader is loaded into the shop, a test tool in your `vendor/` can replace a
  library PrestaShop itself uses: a module that shipped PHPUnit's dependencies broke
  `bin/console prestashop:module uninstall` in PrestaShop 9.1 (another version of
  `nikic/php-parser` got loaded first).
- **Bulk work** (customer, subscriber and order export): run it from a cron task or a console
  command with `Helper\SubscriberImporter` and `Helper\OrderSync`, not inside a storefront
  request.
- **PHP version**: the SDK and this package need PHP 7.4, so they install on every PHP that
  PrestaShop 8 and 9 support from 7.4 up.

## Orders and customers for NewsMAN

Two small classes copy PrestaShop's own objects into what the SDK sends, so a module does not
write that code again. They are the same on PrestaShop 8 and 9.

```php
use Newsman\Bridge\PrestaShop\Mapper\OrderMapper;
use Newsman\Bridge\PrestaShop\Mapper\SubscriberMapper;
use Newsman\Sdk\Helper\OrderSync;

$order = (new OrderMapper())->toOrder(new \Order($orderId));   // Newsman\Sdk\Remarketing\Order
(new OrderSync($client))->saveOrder($listId, $order);

$row = (new SubscriberMapper())->toSubscriber(new \Customer($customerId));   // also an Order, or a customer row
// ['email' => ..., 'firstname' => ..., 'lastname' => ...]
```

- The order: order id, the email and names of the customer, the phone of the invoice address,
  one product per order line (the product id, the quantity, the unit price with tax),
  shipping and discounts with tax, the codes of the cart rules used, the total paid, the
  currency of the order, the date.
- The status is a word, not the translated name: `cheque`, `payment`, `preparation`,
  `shipped`, `delivered`, `order_canceled`, `refund`, `payment_error` for the states
  PrestaShop itself knows (the `PS_OS_*` configuration values); a state the shop added is
  sent as its name in the default language, in lower case with underscores.
- The order lines are read with `Order::getOrderDetailList()`, not `Order::getProducts()`:
  the second needs the currency of the page context and fails in a cron job or a console
  command.
- The result is the SDK's order object: change it before it is sent when your shop needs
  something else (`$order->status('paid')`).
- The subscriber: the email and the names only. Add properties yourself.

Tested with PrestaShop 8.2.8 and 9.1.5.

## Working on this package

```sh
composer update
composer check        # the coding standard, then the tests
composer cs:fix       # applies the coding standard
```

Until the packages are published, `composer.json` takes `newsman/newsman-sdk-php`
from their Git repositories (`repositories`, type `vcs`); these entries go away once the
packages are on Packagist.

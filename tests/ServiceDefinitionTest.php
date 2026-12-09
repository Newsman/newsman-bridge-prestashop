<?php

declare(strict_types=1);

namespace Newsman\Bridge\PrestaShop\Tests;

use Newsman\Bridge\PrestaShop\ClientProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * The service definitions the README gives to module authors (resources/services.example.yml)
 * must load and compile as they are, and with the autowiring lines switched on.
 */
final class ServiceDefinitionTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/newsman-ps-services-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/common.yml');
        @rmdir($this->directory);
    }

    private function compile(string $yaml): ContainerBuilder
    {
        file_put_contents($this->directory . '/common.yml', $yaml);
        $container = new ContainerBuilder();
        (new YamlFileLoader($container, new FileLocator($this->directory)))->load('common.yml');
        $container->compile();

        return $container;
    }

    private static function example(): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/resources/services.example.yml');
    }

    public function testTheExampleGivesTheProviderOfTheModule(): void
    {
        \Configuration::$shop = [];
        \Configuration::$group = [];
        \Configuration::$global = ['MYMODULE_NEWSMAN_USER_ID' => '7', 'MYMODULE_NEWSMAN_API_KEY' => 'abc'];

        $provider = $this->compile(self::example())->get('mymodule.newsman');

        self::assertInstanceOf(ClientProvider::class, $provider);
        self::assertSame('7-abc', $provider->get()->getConfig()->getToken());
        self::assertStringContainsString('my-module/1.2.0', $provider->get()->getConfig()->getUserAgent());
    }

    public function testWithAutowiringAClassThatAsksForTheInterfaceGetsThatProvider(): void
    {
        $yaml = strtr(self::example(), [
            '# autowire: true' => 'autowire: true',
            '# bind: {' => 'bind: {',
            '# MyModule\Service\NewsletterSync: ~' => ServiceConsumer::class . ': ~',
        ]);
        self::assertStringNotContainsString('# autowire', $yaml);

        $container = $this->compile($yaml);
        $consumer = $container->get(ServiceConsumer::class);

        self::assertInstanceOf(ServiceConsumer::class, $consumer);
        self::assertSame($container->get('mymodule.newsman'), $consumer->newsman);
    }
}

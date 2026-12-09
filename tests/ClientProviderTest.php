<?php

declare(strict_types=1);

namespace Newsman\Bridge\PrestaShop\Tests;

use Newsman\Bridge\PrestaShop\ClientProvider;
use Newsman\Bridge\PrestaShop\PrestaShopLogAdapter;
use Newsman\Sdk\Exception\ApiException;
use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Exception\NewsmanException;
use Newsman\Sdk\Testing\MockTransport;
use PHPUnit\Framework\TestCase;

final class ClientProviderTest extends TestCase
{
    protected function setUp(): void
    {
        \Configuration::$shop = [];
        \Configuration::$group = [];
        \Configuration::$global = [];
        \Configuration::$contextShop = 1;
        \Configuration::$contextGroup = 1;
        \PrestaShopLogger::$entries = [];
    }

    private function provider(?MockTransport $transport = null, ?object $logger = null): ClientProvider
    {
        return new ClientProvider('MYMODULE_NEWSMAN_USER_ID', 'MYMODULE_NEWSMAN_API_KEY', 'my-module/1.2.0', $logger, $transport);
    }

    public function testTheClientOfTheCurrentShopUsesItsConfiguration(): void
    {
        \Configuration::$shop[1] = ['MYMODULE_NEWSMAN_USER_ID' => ' 7 ', 'MYMODULE_NEWSMAN_API_KEY' => "abc\n"];
        $transport = new MockTransport();
        $transport->queueResult([['list_id' => '1000', 'list_name' => 'Shop', 'list_type' => 'newsletter']]);

        $lists = $this->provider($transport)->get()->list()->all();

        self::assertSame('Shop', $lists[0]['list_name']);
        $request = $transport->getLastRequest();
        self::assertSame('Bearer 7-abc', $request->getHeaders()['Authorization']);
        self::assertStringContainsString('my-module/1.2.0', $request->getHeaders()['User-Agent']);
    }

    public function testAnotherShopFallsBackToItsOwnGroupThenToTheGlobalValue(): void
    {
        \Configuration::$global = ['MYMODULE_NEWSMAN_USER_ID' => '1', 'MYMODULE_NEWSMAN_API_KEY' => 'global'];
        \Configuration::$group[1] = ['MYMODULE_NEWSMAN_USER_ID' => '5', 'MYMODULE_NEWSMAN_API_KEY' => 'groupone'];
        \Configuration::$group[2] = ['MYMODULE_NEWSMAN_USER_ID' => '6', 'MYMODULE_NEWSMAN_API_KEY' => 'grouptwo'];
        \Configuration::$shop[2] = ['MYMODULE_NEWSMAN_USER_ID' => '9', 'MYMODULE_NEWSMAN_API_KEY' => 'xyz'];
        $provider = $this->provider();

        self::assertSame('9-xyz', $provider->get(2)->getConfig()->getToken());
        // Shop 3 is in group 2 while the context is in group 1.
        self::assertSame('6-grouptwo', $provider->get(3)->getConfig()->getToken());
        self::assertSame('5-groupone', $provider->get()->getConfig()->getToken());

        \Configuration::$group = [];
        self::assertSame('1-global', $this->provider()->get(3)->getConfig()->getToken());
    }

    public function testShopsWithTheSameAccountShareAClient(): void
    {
        \Configuration::$global = ['MYMODULE_NEWSMAN_USER_ID' => '7', 'MYMODULE_NEWSMAN_API_KEY' => 'abc'];
        \Configuration::$shop[2] = ['MYMODULE_NEWSMAN_USER_ID' => '8'];
        $provider = $this->provider();

        self::assertSame($provider->get(), $provider->get(1));
        self::assertNotSame($provider->get(), $provider->get(2));
    }

    public function testAShopWithoutCredentialsIsNotConfigured(): void
    {
        \Configuration::$shop[1] = ['MYMODULE_NEWSMAN_USER_ID' => '7', 'MYMODULE_NEWSMAN_API_KEY' => ''];
        $provider = $this->provider();

        self::assertFalse($provider->isConfigured());
        self::assertFalse($provider->isConfigured(2), 'A key that was never saved comes back as false.');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('NewsMAN is not configured for this shop.');
        $provider->get();
    }

    public function testOneCatchCoversMalformedCredentialsAndApiErrors(): void
    {
        \Configuration::$shop[1] = ['MYMODULE_NEWSMAN_USER_ID' => 'seven', 'MYMODULE_NEWSMAN_API_KEY' => 'abc'];
        $provider = $this->provider();
        self::assertTrue($provider->isConfigured());

        $this->expectException(NewsmanException::class);
        $provider->get();
    }

    public function testFailedCallsAreWrittenToThePrestaShopLogs(): void
    {
        \Configuration::$shop[1] = ['MYMODULE_NEWSMAN_USER_ID' => '7', 'MYMODULE_NEWSMAN_API_KEY' => 'abc'];
        $transport = new MockTransport();
        $transport->queueResult([]);
        $transport->queueError(132, 'Invalid list');

        $client = $this->provider($transport, new PrestaShopLogAdapter())->get();
        $client->list()->all();
        self::assertSame([], \PrestaShopLogger::$entries, 'A call that worked is a debug line, below the default level.');

        try {
            $client->segment()->all(1000);
            self::fail('The API error was expected.');
        } catch (ApiException $exception) {
            self::assertCount(1, \PrestaShopLogger::$entries);
            $entry = \PrestaShopLogger::$entries[0];
            self::assertStringStartsWith('NewsMAN API call segment.all failed with code 132: Invalid list', $entry['message']);
            self::assertStringContainsString('"http_status":400', $entry['message']);
            self::assertStringNotContainsString('abc', $entry['message']);
            self::assertSame(2, $entry['severity']);
            self::assertSame('NewsmanSdk', $entry['objectType']);
            self::assertTrue($entry['allowDuplicate']);
        }
    }

    public function testTheLevelsBecomePrestaShopSeverities(): void
    {
        $logger = new PrestaShopLogAdapter('debug', 'MyModule');
        foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'emergency', 'made-up'] as $level) {
            $logger->log($level, 'Line {n}', ['n' => $level]);
        }

        self::assertSame([1, 1, 1, 2, 3, 4, 4, 3], array_column(\PrestaShopLogger::$entries, 'severity'));
        self::assertSame('Line debug', \PrestaShopLogger::$entries[0]['message']);
        self::assertSame('MyModule', \PrestaShopLogger::$entries[0]['objectType']);
    }

    public function testTheLoggerRefusesWhatItCannotUse(): void
    {
        try {
            new PrestaShopLogAdapter('loud');
            self::fail('An unknown level was accepted.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('loud', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        new PrestaShopLogAdapter('warning', 'My Module');
    }
}

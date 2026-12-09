<?php

declare(strict_types=1);

namespace Newsman\Bridge\PrestaShop\Tests;

use Newsman\Sdk\ClientProviderInterface;

/**
 * A class of a module: it asks for the interface and gets the provider of the module.
 */
final class ServiceConsumer
{
    public ClientProviderInterface $newsman;

    public function __construct(ClientProviderInterface $newsman)
    {
        $this->newsman = $newsman;
    }
}

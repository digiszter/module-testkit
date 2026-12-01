<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\Integration\Adapters;
use SchoolOs\ModuleApi\Integration\AdapterStatus;
use SchoolOs\ModuleApi\Integration\AdapterUnavailable;
use SchoolOs\ModuleApi\Integration\Compatibility;
use SchoolOs\ModuleApi\Integration\IntegrationAdapter;
use SchoolOs\ModuleApi\Integration\IntegrationFunction;

/**
 * The module's own functions' adapters as a test binds them ({@see bind()}), with the host's rules: an unbound instance,
 * an incompatible provider or one without a needed capability is refused ({@see AdapterUnavailable}), and so is a
 * function or port the test did not give it.
 */
final class FakeAdapters implements Adapters
{
    /** @var array<string,IntegrationFunction> */
    private array $functions = [];

    /** @var array<string,array{IntegrationAdapter,object}> function/instance → the provider and its object */
    private array $bound = [];

    /** @param list<IntegrationFunction> $functions the module's functions */
    public function __construct(array $functions)
    {
        foreach ($functions as $function) {
            $this->functions[$function->id] = $function;
        }
    }

    /** Binds an instance to a provider served by `$object` (checked by the host's compatibility rules when asked). */
    public function bind(IntegrationAdapter $adapter, object $object, string $instance = self::DEFAULT): self
    {
        $this->bound[$adapter->function.'/'.$instance] = [$adapter, $object];
        return $this;
    }

    public function adapter(string $function, string $port, string $instance = self::DEFAULT, array $needs = []): object
    {
        $status = $this->status($function, $instance, $needs);
        if (!$status->available()) {
            throw new AdapterUnavailable($function, $instance, $status->reason, $status->reason);
        }
        if (($this->functions[$function]->port ?? null) !== $port) {
            throw new AdapterUnavailable($function, $instance, AdapterUnavailable::FOREIGN, "its port is not $port");
        }
        $object = $this->bound[$function.'/'.$instance][1];
        if (!$object instanceof $port) {
            throw new AdapterUnavailable($function, $instance, AdapterUnavailable::INCOMPATIBLE, "the bound object is no $port");
        }
        return $object;
    }

    public function status(string $function, string $instance = self::DEFAULT, array $needs = []): AdapterStatus
    {
        $definition = $this->functions[$function] ?? null;
        if ($definition === null) {
            return new AdapterStatus($function, $instance, '', AdapterUnavailable::FOREIGN);
        }
        [$adapter] = $this->bound[$function.'/'.$instance] ?? [null];
        if ($adapter === null) {
            return new AdapterStatus($function, $instance, '', AdapterUnavailable::UNBOUND);
        }
        if (Compatibility::problems($definition, $adapter) !== []) {
            return new AdapterStatus($function, $instance, $adapter->provider, AdapterUnavailable::INCOMPATIBLE);
        }
        if (Compatibility::missing($adapter, $needs) !== []) {
            return new AdapterStatus($function, $instance, $adapter->provider, AdapterUnavailable::MISSING_CAPABILITY);
        }
        return new AdapterStatus($function, $instance, $adapter->provider);
    }
}

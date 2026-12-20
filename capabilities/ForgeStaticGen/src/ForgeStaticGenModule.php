<?php

namespace Capability\ForgeStaticGen;

use Capability\ForgeMarkDown\Contracts\ForgeMarkDownInterface;
use Capability\ForgeStaticGen\Contracts\ForgeStaticGenInterface;
use Forge\Core\DI\Container;
use Forge\Core\Module\Attributes\Compatibility;
use Forge\Core\Module\Attributes\ConfigDefaults;
use Forge\Core\Module\Attributes\Module;
use Forge\Core\Module\Attributes\Provides;
use Forge\Core\Module\Attributes\Requires;
use Forge\Core\Module\Traits\RegistersCommands;

#[Module(
    name: 'ForgeStaticGen',
    version: "0.2.6",
    description: "A Basic Static Site Generator by Forge",
    isCli: true,
    author: 'Forge Team',
    license: 'MIT',
    type: 'html',
    tags: ['html', 'static', 'site', 'generator']
)]
#[Requires(interface: ForgeMarkDownInterface::class, version: "0.1.1")]
#[Compatibility(framework: ">=0.1.0", php: ">=8.3")]
#[Provides(interface: ForgeStaticGenInterface::class, version: "0.2.6")]
#[ConfigDefaults(defaults: [])]
class ForgeStaticGenModule
{
    use RegistersCommands;

    public function register(Container $container): void
    {
        $mdParser = $container->get(ForgeMarkDownInterface::class);
        $module = new ForgeStaticGen($mdParser, 'public/static');
        $container->bind(ForgeStaticGenInterface::class, function () use ($module) {
            return $module;
        });

        $container->bind(LayoutBuilder::class, LayoutBuilder::class);
    }

    protected function commands(): array
    {
        return [
            \Capability\ForgeStaticGen\Commands\StaticGenBuildCommand::class,
        ];
    }
}

<?php

namespace App\Tests\Support\Kernel;

use App\Kernel;
use App\Providers\Helloasso\HelloassoClient;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The application kernel with the clients of remote services replaced by
 * fakes (private services cannot be replaced from a test container). Used
 * through UsesFakeRemoteServices.
 *
 * @internal
 */
class FakeRemoteServicesKernel extends Kernel
{
    /**
     * The routes import 'Controller/' relative to the directory of the kernel
     * class: this subclass lives elsewhere, the application is in src/.
     */
    public function getRootDir(/* $triggerDeprecation = true */)
    {
        return \dirname(__DIR__, 3) . '/src';
    }

    protected function build(ContainerBuilder $container)
    {
        parent::build($container);

        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->getDefinition(HelloassoClient::class)->setClass(FakeHelloassoClient::class);
            }
        });
    }
}

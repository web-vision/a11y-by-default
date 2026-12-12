<?php

declare(strict_types=1);

namespace WebVision\A11yByDefault\Tests\Functional\ViewHelpers;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Fluid\Core\Rendering\RenderingContextFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use TYPO3Fluid\Fluid\View\TemplateView;
use WebVision\A11yByDefault\Event\ViewHelpers\ModifyInjectVariablesViewHelperEvent;
use WebVision\A11yByDefault\Exception\InvalidInjectionPlaceException;

final class InjectVariablesViewHelperTest extends FunctionalTestCase
{
    protected bool $initializeDatabase = false;

    protected array $testExtensionsToLoad = ['a11y_by_default'];

    /**
     * @param \Closure(ModifyInjectVariablesViewHelperEvent): void $listener
     */
    private function listen(string $serviceId, \Closure $listener): void
    {
        /** @var Container $container */
        $container = $this->get('service_container');
        $container->set($serviceId, $listener);
        $container->get(ListenerProvider::class)->addListener(ModifyInjectVariablesViewHelperEvent::class, $serviceId);
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function render(string $source, array $variables = []): string
    {
        $context = $this->get(RenderingContextFactory::class)->create();
        $context->getViewHelperResolver()->addNamespace('a11y', 'WebVision\\A11yByDefault\\ViewHelpers');
        $context->getTemplatePaths()->setTemplateSource($source);
        foreach ($variables as $name => $value) {
            $context->getVariableProvider()->add($name, $value);
        }

        return (new TemplateView($context))->render();
    }

    #[Test]
    public function rendersItsChildrenWithTheTemplateVariablesWithoutListeners(): void
    {
        $this->assertSame(
            'CHECK: test1234',
            $this->render('<a11y:injectVariables identifier="nothing">CHECK: {value}</a11y:injectVariables>', ['value' => 'test1234']),
        );
    }

    #[Test]
    public function dispatchesTheEventOncePerPlaceWithItsIdentifier(): void
    {
        $identifiers = [];
        $this->listen('test.inject.identifiers', static function (ModifyInjectVariablesViewHelperEvent $event) use (&$identifiers): void {
            $identifiers[] = $event->getIdentifier();
        });

        $this->render('<a11y:injectVariables identifier="first">a</a11y:injectVariables><a11y:injectVariables identifier="second">b</a11y:injectVariables>');

        $this->assertSame(['first', 'second'], $identifiers);
    }

    #[Test]
    public function localVariablesOnlyReachTheChildrenOfThePlace(): void
    {
        $this->listen('test.inject.local', static function (ModifyInjectVariablesViewHelperEvent $event): void {
            if ($event->getIdentifier() === 'place') {
                $event->getLocalVariableProvider()->add('value', 'local');
            }
        });

        $this->assertSame(
            'global local global',
            $this->render('{value} <a11y:injectVariables identifier="place">{value}</a11y:injectVariables> {value}', ['value' => 'global']),
        );
    }

    #[Test]
    public function globalVariablesSetByAListenerStayAfterThePlace(): void
    {
        $this->listen('test.inject.global', static function (ModifyInjectVariablesViewHelperEvent $event): void {
            $event->getGlobalVariableProvider()->add('added', 'kept');
        });

        $this->assertSame(
            'inside kept, after kept',
            $this->render('<a11y:injectVariables identifier="place">inside {added}</a11y:injectVariables>, after {added}'),
        );
    }

    #[Test]
    public function refusesAnEmptyIdentifier(): void
    {
        $this->expectException(InvalidInjectionPlaceException::class);
        $this->expectExceptionCode(1797189210);

        $this->render('<a11y:injectVariables identifier="">x</a11y:injectVariables>');
    }
}

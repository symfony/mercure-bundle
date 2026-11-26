<?php

/*
 * This file is part of the Mercure Component project.
 *
 * (c) Kévin Dunglas <dunglas@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Symfony\Bundle\MercureBundle\Tests\DependencyInjection;

use Lcobucci\JWT\Signer\Key;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MercureBundle\DependencyInjection\MercureExtension;
use Symfony\Bundle\MercureBundle\EventListener\ClearSubscriberCookieOnLogoutListener;
use Symfony\Bundle\MercureBundle\HubFactory;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Mercure\Hub;
use Symfony\Component\Mercure\HubRegistry;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Mercure\Jwt\LcobucciFactory;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\Jwt\WebTokenFactory;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\RemoteHubInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * @author Kévin Dunglas <dunglas@gmail.com>
 */
final class MercureExtensionTest extends TestCase
{
    public function testExtensionMinimum()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertTrue($container->hasDefinition('mercure.hub.default')); // Hub instance
        $this->assertFalse($container->hasDefinition('mercure.hub.default.publisher'));
        $this->assertFalse($container->hasDefinition('mercure.hub.default.jwt_provider'));
        $this->assertTrue($container->hasDefinition('mercure.hub.default.jwt.provider'));
        $this->assertSame($config['mercure']['hubs']['default']['url'], $container->getDefinition('mercure.hub.default')->getArgument(0));
        $this->assertSame($config['mercure']['hubs']['default']['jwt'], $container->getDefinition('mercure.hub.default.jwt.provider')->getArgument(0));
        $this->assertSame(ProtocolVersion::V1, $container->getDefinition('mercure.hub.default')->getArgument(6));
        $this->assertNull($container->getDefinition('mercure.hub.default')->getArgument(5));

        $this->assertArrayHasKey('Symfony\Component\Mercure\HubInterface $default', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\RemoteHubInterface $default', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $default', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $default', $container->getAliases());

        $this->assertArrayHasKey('Symfony\Component\Mercure\HubInterface $defaultHub', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\RemoteHubInterface $defaultHub', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $defaultPublisher', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $defaultProvider', $container->getAliases());

        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $defaultTokenProvider', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $defaultTokenFactory', $container->getAliases());
        $this->assertFalse($container->hasAlias(\Symfony\Component\Mercure\PublisherInterface::class));
        $this->assertFalse($container->hasAlias(\Symfony\Component\Mercure\Publisher::class));
    }

    public function testExtension()
    {
        $config = [
            'mercure' => [
                'default_hub' => 'managed',
                'hubs' => [
                    'demo' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'public_url' => 'https://example.com/.well-known/mercure',
                        'jwt' => [
                            'value' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                        ],
                    ],
                    'managed' => [
                        'url' => 'https://demo.mercure.rocks/managed',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                            'publish' => ['*'],
                            'subscribe' => 'https://example.com/book/1.jsonld',
                        ],
                        'protocol_version' => '0.x',
                    ],
                    'managed2' => [
                        'url' => 'https://demo.mercure.rocks/managed',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                            'algorithm' => 'rsa.sha512',
                            'passphrase' => 'test',
                            'publish' => ['*'],
                            'subscribe' => 'https://example.com/book/1.jsonld',
                        ],
                        'protocol_version' => '0.x',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertTrue($container->hasDefinition('mercure.hub.managed')); // Hub instance
        $this->assertFalse($container->hasDefinition('mercure.hub.managed.publisher'));
        $this->assertTrue($container->hasDefinition('mercure.hub.managed.jwt.provider'));
        $this->assertTrue($container->hasDefinition('mercure.hub.managed.jwt.factory'));
        $this->assertSame(LcobucciFactory::class, $container->getDefinition('mercure.hub.managed.jwt.factory')->getClass());
        $this->assertSame($config['mercure']['hubs']['managed']['url'], $container->getDefinition('mercure.hub.managed')->getArgument(0));
        $this->assertSame($config['mercure']['hubs']['managed']['jwt']['secret'], $container->getDefinition('mercure.hub.managed.jwt.factory')->getArgument(0));
        $this->assertSame(ProtocolVersion::Legacy, $container->getDefinition('mercure.hub.managed')->getArgument(6));
        $this->assertNull($container->getDefinition('mercure.hub.managed')->getArgument(5));
        $this->assertEquals(
            [
                new Definition(Grant::class, [[Grant::ACTION_PUBLISH], $config['mercure']['hubs']['managed']['jwt']['publish']]),
                new Definition(Grant::class, [[Grant::ACTION_SUBSCRIBE], [$config['mercure']['hubs']['managed']['jwt']['subscribe']]]),
            ],
            $container->getDefinition('mercure.hub.managed.jwt.provider')->getArgument(1)
        );

        $this->assertArrayHasKey('Symfony\Component\Mercure\HubInterface $managed', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $managed', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $managed', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $managed', $container->getAliases());

        $this->assertArrayHasKey('Symfony\Component\Mercure\HubInterface $managedHub', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $managedPublisher', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $managedProvider', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $managedFactory', $container->getAliases());

        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $managedTokenProvider', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $managedTokenFactory', $container->getAliases());

        $this->assertTrue($container->hasDefinition('mercure.hub.managed2')); // Hub instance
        $this->assertFalse($container->hasDefinition('mercure.hub.managed2.publisher'));
        $this->assertTrue($container->hasDefinition('mercure.hub.managed2.jwt.provider'));
        $this->assertTrue($container->hasDefinition('mercure.hub.managed2.jwt.factory'));
        $this->assertSame($config['mercure']['hubs']['managed2']['url'], $container->getDefinition('mercure.hub.managed2')->getArgument(0));
        $this->assertSame($config['mercure']['hubs']['managed2']['jwt']['secret'], $container->getDefinition('mercure.hub.managed2.jwt.factory')->getArgument(0));
        $this->assertSame($config['mercure']['hubs']['managed2']['jwt']['algorithm'], $container->getDefinition('mercure.hub.managed2.jwt.factory')->getArgument(1));
        $this->assertSame($config['mercure']['hubs']['managed2']['jwt']['passphrase'], $container->getDefinition('mercure.hub.managed2.jwt.factory')->getArgument(3));
        $this->assertEquals(
            [
                new Definition(Grant::class, [[Grant::ACTION_PUBLISH], $config['mercure']['hubs']['managed2']['jwt']['publish']]),
                new Definition(Grant::class, [[Grant::ACTION_SUBSCRIBE], [$config['mercure']['hubs']['managed2']['jwt']['subscribe']]]),
            ],
            $container->getDefinition('mercure.hub.managed2.jwt.provider')->getArgument(1)
        );
        $this->assertSame(ProtocolVersion::Legacy, $container->getDefinition('mercure.hub.managed2')->getArgument(6));
        $this->assertNull($container->getDefinition('mercure.hub.managed2')->getArgument(5));

        $this->assertArrayHasKey('Symfony\Component\Mercure\HubInterface $managed2', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $managed2', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $managed2', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $managed2', $container->getAliases());

        $this->assertArrayHasKey('Symfony\Component\Mercure\HubInterface $managed2Hub', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $managed2Publisher', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $managed2Provider', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $managed2Factory', $container->getAliases());

        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $managed2TokenProvider', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $managed2TokenFactory', $container->getAliases());

        $this->assertTrue($container->hasDefinition('mercure.hub.demo')); // Hub instance
        $this->assertFalse($container->hasDefinition('mercure.hub.demo.publisher'));
        $this->assertTrue($container->hasDefinition('mercure.hub.demo.jwt.provider'));
        $this->assertFalse($container->hasDefinition('mercure.hub.demo.jwt.factory'));
        $this->assertSame($config['mercure']['hubs']['demo']['url'], $container->getDefinition('mercure.hub.demo')->getArgument(0));
        $this->assertSame($config['mercure']['hubs']['demo']['public_url'], $container->getDefinition('mercure.hub.demo')->getArgument(3));
        $this->assertSame($config['mercure']['hubs']['demo']['jwt']['value'], $container->getDefinition('mercure.hub.demo.jwt.provider')->getArgument(0));
        $this->assertSame(ProtocolVersion::V1, $container->getDefinition('mercure.hub.demo')->getArgument(6));
        $this->assertNull($container->getDefinition('mercure.hub.demo')->getArgument(5));

        $this->assertArrayHasKey('Symfony\Component\Mercure\HubInterface $demo', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $demo', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $demo', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $demo', $container->getAliases());

        $this->assertArrayHasKey('Symfony\Component\Mercure\HubInterface $demoHub', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $demoPublisher', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $demoProvider', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $demoFactory', $container->getAliases());

        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $demoTokenProvider', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $demoTokenFactory', $container->getAliases());
    }

    public function testNamedHubsShorthandConfig()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    [
                        'name' => 'default',
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                    [
                        'name' => 'managed',
                        'url' => 'https://demo.mercure.rocks/managed',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertFalse($container->hasDefinition('mercure.hub.default.jwt_provider'));
        $this->assertFalse($container->hasDefinition('mercure.hub.default.publisher'));
        $this->assertTrue($container->hasDefinition('mercure.hub.default.jwt.provider'));
        $this->assertSame('https://demo.mercure.rocks/hub', $container->getDefinition('mercure.hub.default')->getArgument(0));
        $this->assertSame('eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU', $container->getDefinition('mercure.hub.default.jwt.provider')->getArgument(0));
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $defaultPublisher', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\PublisherInterface $managedPublisher', $container->getAliases());

        $container->getDefinition(HubRegistry::class)->setPublic(true);
        $container->compile();

        $registry = $container->get(HubRegistry::class);

        $this->assertSame($config['mercure']['hubs'][0]['url'], $registry->getHub()->getUrl());
        $this->assertSame($config['mercure']['hubs'][0]['url'], $registry->getHub('default')->getUrl());
        $this->assertSame($config['mercure']['hubs'][1]['url'], $registry->getHub('managed')->getUrl());
        $this->assertSame(ProtocolVersion::V1, $registry->getHub()->getProtocolVersion());
        $this->assertSame('__Secure-mercure_access_token', $registry->getHub()->getCookieName());
    }

    public function testProfilerRegistersTraceableHubOnly()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => true]));
        (new MercureExtension())->load($config, $container);

        $this->assertTrue($container->hasDefinition('mercure.hub.default.traceable'));
        $this->assertSame([['method' => 'reset']], $container->getDefinition('mercure.hub.default.traceable')->getTag('kernel.reset'));
        $this->assertFalse($container->hasDefinition('mercure.hub.default.publisher'));
        $this->assertFalse($container->hasDefinition('mercure.hub.default.publisher.traceable'));
        $this->assertTrue($container->hasDefinition('data_collector.mercure'));
    }

    public function testUndefinedDefaultHubThrows()
    {
        $config = [
            'mercure' => [
                'default_hub' => 'missing',
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                    'other' => [
                        'url' => 'https://other.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                ],
            ],
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The "mercure.default_hub" option refers to the "missing" hub, which is not defined. Defined hubs: "default", "other".');

        (new MercureExtension())->load($config, new ContainerBuilder(new ParameterBag(['kernel.debug' => false])));
    }

    public function testExtensionBuiltin()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    [
                        'name' => 'default',
                        'public_url' => 'https://demo.mercure.rocks/hub',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $definition = $container->getDefinition('mercure.hub.default');

        $this->assertSame([HubFactory::class, 'create'], $definition->getFactory());
        $this->assertNull($definition->getArgument(0));
        $this->assertNull($definition->getArgument(1));
        $this->assertNull($definition->getArgument(2));
        $this->assertSame('https://demo.mercure.rocks/hub', $definition->getArgument(3));
        $this->assertSame(ProtocolVersion::V1, $definition->getArgument(6));

        // a built-in hub is autowirable too, which it was not while it was registered
        // under a class of its own only when the extension guessed it at build time
        $this->assertArrayHasKey('Symfony\\Component\\Mercure\\HubInterface $default', $container->getAliases());
        $this->assertArrayHasKey('Symfony\\Component\\Mercure\\HubInterface $defaultHub', $container->getAliases());
        $this->assertFalse($container->hasAlias(RemoteHubInterface::class));
        $this->assertArrayNotHasKey('Symfony\\Component\\Mercure\\RemoteHubInterface $default', $container->getAliases());
    }

    /**
     * The report in #120: the recipe's "%env(default::MERCURE_URL)%" resolves to null under
     * Docker Compose, which used to reach Hub::__construct() and fail on its string $url.
     */
    public function testExtensionBuiltinThroughAnEmptyUrlEnvironmentVariable()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => null,
                        'public_url' => 'https://demo.mercure.rocks/hub',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $definition = $container->getDefinition('mercure.hub.default');

        $this->assertSame([HubFactory::class, 'create'], $definition->getFactory());
        $this->assertNull($definition->getArgument(0));
    }

    public function testEmptyUrlDoesNotAliasRemoteHubInterface()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => '',
                        'public_url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertArrayHasKey('Symfony\Component\Mercure\HubInterface $default', $container->getAliases());
        $this->assertFalse($container->hasAlias(RemoteHubInterface::class));
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\RemoteHubInterface $default', $container->getAliases());
    }

    public function testExtensionProtocolVersion10()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                        'protocol_version' => '1.0',
                        'cookie_name' => 'custom_cookie',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertSame(ProtocolVersion::V1, $container->getDefinition('mercure.hub.default')->getArgument(6));
        $this->assertSame('custom_cookie', $container->getDefinition('mercure.hub.default')->getArgument(5));
    }

    public function testExtensionWithCustomHttpClient()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                        'http_client' => 'app.mercure_http_client',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $httpClient = $container->getDefinition('mercure.hub.default')->getArgument(4);
        $this->assertSame('app.mercure_http_client', (string) $httpClient);
        $this->assertSame(ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $httpClient->getInvalidBehavior());
    }

    public function testExtensionDefaultsToGlobalHttpClient()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $httpClient = $container->getDefinition('mercure.hub.default')->getArgument(4);
        $this->assertSame('http_client', (string) $httpClient);
        $this->assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $httpClient->getInvalidBehavior());
    }

    public function testDebugModeDefaultsToPrefixLessCookieName()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                    'custom' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                        'cookie_name' => '__Secure-custom',
                    ],
                    'legacy' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                        'protocol_version' => '0.x',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => true]));
        (new MercureExtension())->load($config, $container);

        $this->assertSame('mercure_access_token', $container->getDefinition('mercure.hub.default')->getArgument(5));
        $this->assertSame('__Secure-custom', $container->getDefinition('mercure.hub.custom')->getArgument(5));
        $this->assertNull($container->getDefinition('mercure.hub.legacy')->getArgument(5));
    }

    public function testLegacyHubUsesLcobucciFactoryWithLegacyProtocolVersion()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                        ],
                        'protocol_version' => '0.x',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $definition = $container->getDefinition('mercure.hub.default.jwt.factory');
        $this->assertSame(LcobucciFactory::class, $definition->getClass());
        $this->assertSame('!ChangeMe!', $definition->getArgument(0));
        $this->assertNull($definition->getArgument(2));
        $this->assertSame(ProtocolVersion::Legacy, $definition->getArgument(4));
    }

    public function testV1HubUsesLcobucciFactoryWithV1ProtocolVersion()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com'],
                        ],
                        'protocol_version' => '1.0',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $definition = $container->getDefinition('mercure.hub.default.jwt.factory');
        $this->assertSame(LcobucciFactory::class, $definition->getClass());
        $this->assertSame('!ChangeMe!', $definition->getArgument(0));
        // an RFC 9068 access token without an "exp" claim gets rejected by a resource server; unlike
        // the legacy claim, protocol 1.0 must not leave this factory's default lifetime as "unset".
        $this->assertSame(0, $definition->getArgument(2));
        $this->assertSame(ProtocolVersion::V1, $definition->getArgument(4));
    }

    public function testV1HubWithSecretButWithoutIssuerFailsAtCompileTime()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                            'claims' => ['sub' => 'app', 'client_id' => 'app'],
                        ],
                        'protocol_version' => '1.0',
                    ],
                ],
            ],
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The "mercure.hubs.default.jwt.claims" option must define the "iss" claim');

        (new MercureExtension())->load($config, new ContainerBuilder(new ParameterBag(['kernel.debug' => false])));
    }

    public function testV1HubDefaultsClientIdAndSubjectToTheIssuer()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com'],
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertSame(
            ['iss' => 'https://example.com', 'client_id' => 'https://example.com', 'sub' => 'https://example.com', 'aud' => 'https://demo.mercure.rocks/hub'],
            $container->getDefinition('mercure.hub.default.jwt.factory.default_claims')->getArgument(1)
        );
    }

    public function testV1HubDefaultsSubjectToTheClientId()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com', 'client_id' => 'app'],
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $claims = $container->getDefinition('mercure.hub.default.jwt.factory.default_claims')->getArgument(1);
        $this->assertSame('app', $claims['client_id']);
        $this->assertSame('app', $claims['sub']);
    }

    public function testV1HubKeepsExplicitClientIdAndSubject()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com', 'sub' => 'user-42', 'client_id' => 'app'],
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $claims = $container->getDefinition('mercure.hub.default.jwt.factory.default_claims')->getArgument(1);
        $this->assertSame('app', $claims['client_id']);
        $this->assertSame('user-42', $claims['sub']);
    }

    public function testV1HubWithCustomFactoryGetsNoDefaultClientIdOrSubject()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'factory' => 'app.token_factory',
                            'claims' => ['iss' => 'https://example.com'],
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertSame(
            ['iss' => 'https://example.com', 'aud' => 'https://demo.mercure.rocks/hub'],
            $container->getDefinition('mercure.hub.default.jwt.factory.default_claims')->getArgument(1)
        );
    }

    public function testLegacyHubWithoutClaimsIsNotWrappedInDefaultClaims()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                        ],
                        'protocol_version' => '0.x',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        // a 0.x hub without "jwt.claims" must keep minting byte-identical legacy tokens: no
        // DefaultClaimsTokenFactory wrapper, no auto-derived "aud" claim
        $this->assertFalse($container->hasDefinition('mercure.hub.default.jwt.factory.default_claims'));
    }

    public function testLegacyHubWithExplicitClaimsIsWrappedWithoutAudDefault()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com'],
                        ],
                        'protocol_version' => '0.x',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        // explicitly configured claims are honored on a 0.x hub, but the "aud" default stays
        // protocol 1.0 only: the legacy protocol has no audience expectation
        $this->assertSame(
            ['iss' => 'https://example.com'],
            $container->getDefinition('mercure.hub.default.jwt.factory.default_claims')->getArgument(1)
        );
    }

    public function testV1HubUsesWebTokenFactoryFromJwksUriWhenConfigured()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'jwks_uri' => 'https://example.com/jwks.json',
                            'key_id' => 'key1',
                            'claims' => ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com'],
                        ],
                        'protocol_version' => '1.0',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension(webTokenLibraryInstalled: true))->load($config, $container);

        $definition = $container->getDefinition('mercure.hub.default.jwt.factory');
        $this->assertSame(WebTokenFactory::class, $definition->getClass());
        $this->assertSame([WebTokenFactory::class, 'fromJwksUri'], $definition->getFactory());
        $this->assertSame('https://example.com/jwks.json', $definition->getArgument('$jwksUri'));
        $this->assertSame('key1', $definition->getArgument('$keyId'));
        $this->assertSame(0, $definition->getArgument('$jwtLifetime'));
        // WebTokenFactory names algorithms by their JWA name, LcobucciFactory does not
        $this->assertSame('HS256', $definition->getArgument('$algorithm'));
    }

    public function testSecretHubDefaultsToTheLcobucciAlgorithmName()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => ['secret' => '!ChangeMe!', 'claims' => ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com']],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertSame('hmac.sha256', $container->getDefinition('mercure.hub.default.jwt.factory')->getArgument(1));
    }

    public function testJwksUriWithoutWebTokenLibraryThrows()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'jwks_uri' => 'https://example.com/jwks.json',
                            'claims' => ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com'],
                        ],
                        'protocol_version' => '1.0',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('web-token/jwt-library');

        (new MercureExtension(webTokenLibraryInstalled: false))->load($config, $container);
    }

    public function testV1HubWithSecretAndClaimsMintsATokenEndToEnd()
    {
        if (!class_exists(Key\InMemory::class)) {
            $this->markTestSkipped('requires lcobucci/jwt.');
        }

        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!ChangeMe!ChangeMe!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com'],
                        ],
                        'protocol_version' => '1.0',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $container->getDefinition(HubRegistry::class)->setPublic(true);
        $container->compile();

        // The whole point of this test: FactoryTokenProvider must actually forward the "claims"
        // (plus the auto-derived "aud") down to LcobucciFactory, or this throws.
        $jwt = $container->get(HubRegistry::class)->getHub()->getProvider()->getJwt();

        $this->assertMatchesRegularExpression('/^[\w-]+\.[\w-]+\.[\w-]+$/', $jwt);
    }

    public function testV1HubDefaultsAudienceToTheHubUrl()
    {
        if (!class_exists(Key\InMemory::class)) {
            $this->markTestSkipped('requires lcobucci/jwt.');
        }

        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!ChangeMe!ChangeMe!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com'],
                        ],
                        'protocol_version' => '1.0',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertSame(
            ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com', 'aud' => 'https://demo.mercure.rocks/hub'],
            $container->getDefinition('mercure.hub.default.jwt.factory.default_claims')->getArgument(1)
        );
    }

    public function testV1HubPublisherAudienceIncludesTheHubUrl()
    {
        if (!class_exists(Key\InMemory::class)) {
            $this->markTestSkipped('requires lcobucci/jwt.');
        }

        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'http://mercure/.well-known/mercure',
                        'public_url' => 'https://example.com/.well-known/mercure',
                        'jwt' => [
                            'secret' => '!ChangeMe!ChangeMe!ChangeMe!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com'],
                        ],
                        'protocol_version' => '1.0',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);
        $container->getDefinition(HubRegistry::class)->setPublic(true);
        $container->compile();

        $hub = $container->get(HubRegistry::class)->getHub();
        $audience = static fn (string $jwt): mixed => json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/'), true), true)['aud'];

        $this->assertSame(['http://mercure/.well-known/mercure', 'https://example.com/.well-known/mercure'], $audience($hub->getProvider()->getJwt()));
        $this->assertSame('https://example.com/.well-known/mercure', $audience($hub->getFactory()->create()));
    }

    /**
     * @dataProvider splitPublisherSubscriberSecretsProvider
     */
    public function testV1SplitPublisherSubscriberAudiences(string $subscriberSecret)
    {
        if (!class_exists(Key\InMemory::class)) {
            $this->markTestSkipped('requires lcobucci/jwt.');
        }

        $claims = ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com'];
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'http://mercure/.well-known/mercure',
                        'public_url' => 'https://example.com/.well-known/mercure',
                        'protocol_version' => '1.0',
                        'publisher' => ['secret' => '!ChangeMe!ChangeMe!ChangeMe!ChangeMe!', 'claims' => $claims, 'topics' => ['*']],
                        'subscriber' => ['secret' => $subscriberSecret, 'claims' => $claims],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);
        $container->getDefinition(HubRegistry::class)->setPublic(true);
        $container->compile();

        $hub = $container->get(HubRegistry::class)->getHub();
        $audience = static fn (string $jwt): mixed => json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/'), true), true)['aud'];

        $this->assertSame(['http://mercure/.well-known/mercure', 'https://example.com/.well-known/mercure'], $audience($hub->getProvider()->getJwt()));
        $this->assertSame('https://example.com/.well-known/mercure', $audience($hub->getFactory()->create()));
    }

    public static function splitPublisherSubscriberSecretsProvider(): iterable
    {
        yield 'shared factory' => ['!ChangeMe!ChangeMe!ChangeMe!ChangeMe!'];
        yield 'separate factories' => ['!Subscriber!Subscriber!Subscriber!'];
    }

    public function testV1PublisherKeepsAnExplicitAudience()
    {
        $claims = ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com'];
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'http://mercure/.well-known/mercure',
                        'protocol_version' => '1.0',
                        'publisher' => ['secret' => '!ChangeMe!ChangeMe!ChangeMe!ChangeMe!', 'claims' => $claims + ['aud' => 'https://example.com/hub']],
                        'subscriber' => ['secret' => '!ChangeMe!ChangeMe!ChangeMe!ChangeMe!', 'claims' => $claims],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertNull($container->getDefinition('mercure.hub.default.jwt.provider')->getFactory());
    }

    public function testV1HubPublisherKeepsAnExplicitAudience()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'http://mercure/.well-known/mercure',
                        'jwt' => [
                            'secret' => '!ChangeMe!ChangeMe!ChangeMe!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com', 'aud' => 'https://example.com/hub'],
                        ],
                        'protocol_version' => '1.0',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertNull($container->getDefinition('mercure.hub.default.jwt.provider')->getFactory());
    }

    public function testLegacyHubPublisherHasNoAudience()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'http://mercure/.well-known/mercure',
                        'jwt' => ['secret' => '!ChangeMe!ChangeMe!ChangeMe!ChangeMe!'],
                        'protocol_version' => '0.x',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertNull($container->getDefinition('mercure.hub.default.jwt.provider')->getFactory());
    }

    public function testV1HubFactoryIncludesDefaultClaimsForDirectCallers()
    {
        if (!class_exists(Key\InMemory::class)) {
            $this->markTestSkipped('requires lcobucci/jwt.');
        }

        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'secret' => '!ChangeMe!ChangeMe!ChangeMe!ChangeMe!',
                            'claims' => ['iss' => 'https://example.com', 'sub' => 'https://example.com', 'client_id' => 'https://example.com'],
                        ],
                        'protocol_version' => '1.0',
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $container->getDefinition(HubRegistry::class)->setPublic(true);
        $container->compile();

        // HubInterface::getFactory() is what Authorization::createCookie() and the Twig mercure()
        // function call directly, bypassing FactoryTokenProvider. Without the default claims baked
        // into the factory itself, this would throw for a missing "iss"/"aud"/"sub"/"client_id".
        $jwt = $container->get(HubRegistry::class)->getHub()->getFactory()->create([new Grant([Grant::ACTION_SUBSCRIBE], ['https://example.com/topic'])]);

        $this->assertMatchesRegularExpression('/^[\w-]+\.[\w-]+\.[\w-]+$/', $jwt);
    }

    public function testExtensionWithSplitPublisherSubscriber()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'protocol_version' => '0.x',
                        'publisher' => [
                            'secret' => 'publisher-key',
                            'topics' => ['*'],
                        ],
                        'subscriber' => [
                            'secret' => 'subscriber-key',
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        // Publisher factory is separate because secrets differ
        $this->assertTrue($container->hasDefinition('mercure.hub.default.publisher.jwt.factory'));
        $this->assertSame('publisher-key', $container->getDefinition('mercure.hub.default.publisher.jwt.factory')->getArgument(0));

        // Subscriber factory is separate
        $this->assertTrue($container->hasDefinition('mercure.hub.default.subscriber.jwt.factory'));
        $this->assertSame('subscriber-key', $container->getDefinition('mercure.hub.default.subscriber.jwt.factory')->getArgument(0));

        // No shared factory
        $this->assertFalse($container->hasDefinition('mercure.hub.default.jwt.factory'));

        // The publisher token only grants publishing
        $this->assertTrue($container->hasDefinition('mercure.hub.default.jwt.provider'));
        $this->assertSame('.lazy.mercure.hub.default.publisher.jwt.factory', (string) $container->getDefinition('mercure.hub.default.jwt.provider')->getArgument(0));
        $grants = $container->getDefinition('mercure.hub.default.jwt.provider')->getArgument(1);
        $this->assertCount(2, $grants);
        $this->assertSame([Grant::ACTION_PUBLISH], $grants[0]->getArgument(0));
        $this->assertSame(['*'], $grants[0]->getArgument(1));
        $this->assertSame([Grant::ACTION_SUBSCRIBE], $grants[1]->getArgument(0));
        $this->assertSame([], $grants[1]->getArgument(1));

        // Subscriber tokens are signed with the subscriber key
        $this->assertSame('.lazy.mercure.hub.default.subscriber.jwt.factory', (string) $container->getDefinition('mercure.hub.default')->getArgument(2));

        // TokenFactory aliases exist (subscriber factory)
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $default', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $defaultFactory', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $defaultTokenFactory', $container->getAliases());

        // TokenProvider aliases exist
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $default', $container->getAliases());
    }

    public function testSplitPublisherAndSubscriberTokensAreSignedWithTheirOwnKey()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'protocol_version' => '0.x',
                        'publisher' => [
                            'secret' => str_repeat('p', 32),
                            'topics' => ['*'],
                        ],
                        'subscriber' => [
                            'secret' => str_repeat('s', 32),
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);
        $container->getDefinition(HubRegistry::class)->setPublic(true);
        $container->compile();

        $hub = $container->get(HubRegistry::class)->getHub();
        $verify = static function (string $jwt, string $key): bool {
            [$header, $payload, $signature] = explode('.', $jwt);

            return hash_equals(rtrim(strtr(base64_encode(hash_hmac('sha256', "$header.$payload", $key, true)), '+/', '-_'), '='), $signature);
        };

        $this->assertTrue($verify($hub->getProvider()->getJwt(), str_repeat('p', 32)));
        $this->assertTrue($verify($hub->getFactory()->create([new Grant([Grant::ACTION_SUBSCRIBE], ['https://example.com/topic'])]), str_repeat('s', 32)));
    }

    public function testExtensionPublisherOnlyNoSubscriber()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'publisher' => [
                            'value' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertTrue($container->hasDefinition('mercure.hub.default'));
        $this->assertTrue($container->hasDefinition('mercure.hub.default.jwt.provider'));
        $this->assertSame(
            'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
            $container->getDefinition('mercure.hub.default.jwt.provider')->getArgument(0)
        );

        // No token factory aliases
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $default', $container->getAliases());
        $this->assertArrayNotHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $defaultTokenFactory', $container->getAliases());

        // Token provider aliases exist
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $default', $container->getAliases());
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenProviderInterface $defaultProvider', $container->getAliases());
    }

    public function testExtensionPublisherProviderSubscriberFactory()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'publisher' => [
                            'provider' => 'app.custom_token_provider',
                        ],
                        'subscriber' => [
                            'factory' => 'app.custom_token_factory',
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertTrue($container->hasDefinition('mercure.hub.default'));
        // Provider is used directly by reference
        $hubDef = $container->getDefinition('mercure.hub.default');
        $this->assertSame('app.custom_token_provider', (string) $hubDef->getArgument(1));

        // No JWT provider service registered (custom service used directly)
        $this->assertFalse($container->hasDefinition('mercure.hub.default.jwt.provider'));

        $this->assertSame('.lazy.mercure.hub.default.subscriber.jwt.factory.default_claims', (string) $hubDef->getArgument(2));
        $this->assertSame('app.custom_token_factory', (string) $container->getDefinition('mercure.hub.default.subscriber.jwt.factory.default_claims')->getArgument(0));
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $default', $container->getAliases());
    }

    public function testExtensionPublisherValueSubscriberSecret()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'protocol_version' => '0.x',
                        'publisher' => [
                            'value' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                        ],
                        'subscriber' => [
                            'secret' => 'subscriber-key',
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $this->assertSame(StaticTokenProvider::class, $container->getDefinition('mercure.hub.default.jwt.provider')->getClass());
        $this->assertSame('subscriber-key', $container->getDefinition('mercure.hub.default.subscriber.jwt.factory')->getArgument(0));
        $this->assertSame('.lazy.mercure.hub.default.subscriber.jwt.factory', (string) $container->getDefinition('mercure.hub.default')->getArgument(2));
    }

    public function testExtensionBuiltinHubWithSubscriberOnly()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'public_url' => 'https://demo.mercure.rocks/hub',
                        'protocol_version' => '0.x',
                        'subscriber' => [
                            'secret' => 'subscriber-key',
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        $definition = $container->getDefinition('mercure.hub.default');
        $this->assertNull($definition->getArgument(1));
        $this->assertSame('.lazy.mercure.hub.default.subscriber.jwt.factory', (string) $definition->getArgument(2));
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $default', $container->getAliases());
    }

    public function testExtensionSubscriberOnlyRequiresPublisherWithUrl()
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('You must specify at least one of "publisher", "jwt", and "jwt_provider".');

        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'subscriber' => [
                            'secret' => 'subscriber-key',
                        ],
                    ],
                ],
            ],
        ];

        (new MercureExtension())->load($config, new ContainerBuilder(new ParameterBag(['kernel.debug' => false])));
    }

    public function testExtensionCannotMixJwtAndPublisher()
    {
        $this->expectException(InvalidConfigurationException::class);

        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => [
                            'value' => 'some-token',
                        ],
                        'publisher' => [
                            'value' => 'another-token',
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);
    }

    public function testExtensionSharedSecretOptimization()
    {
        $config = [
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'protocol_version' => '0.x',
                        'publisher' => [
                            'secret' => '!SameKey!',
                            'topics' => ['*'],
                        ],
                        'subscriber' => [
                            'secret' => '!SameKey!',
                        ],
                    ],
                ],
            ],
        ];

        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load($config, $container);

        // Shared-secret optimization: single LcobucciFactory as mercure.hub.default.jwt.factory
        $this->assertTrue($container->hasDefinition('mercure.hub.default.jwt.factory'));
        $this->assertSame('!SameKey!', $container->getDefinition('mercure.hub.default.jwt.factory')->getArgument(0));

        // No separate publisher/subscriber factories
        $this->assertFalse($container->hasDefinition('mercure.hub.default.publisher.jwt.factory'));
        $this->assertFalse($container->hasDefinition('mercure.hub.default.subscriber.jwt.factory'));

        // Publisher and subscriber share the lazy factory
        $this->assertSame('.lazy.mercure.hub.default.jwt.factory', (string) $container->getDefinition('mercure.hub.default.jwt.provider')->getArgument(0));
        $this->assertSame('.lazy.mercure.hub.default.jwt.factory', (string) $container->getDefinition('mercure.hub.default')->getArgument(2));
        $this->assertArrayHasKey('Symfony\Component\Mercure\Jwt\TokenFactoryInterface $default', $container->getAliases());
    }

    public function testClearsTheSubscriberCookieOnLogoutByDefault()
    {
        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load([
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                ],
            ],
        ], $container);

        $this->assertTrue($container->hasDefinition(ClearSubscriberCookieOnLogoutListener::class));
        $this->assertSame(
            [
                ['event' => LogoutEvent::class, 'method' => 'onLogout'],
                ['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -20],
            ],
            $container->getDefinition(ClearSubscriberCookieOnLogoutListener::class)->getTag('kernel.event_listener')
        );
    }

    public function testClearCookieOnLogoutCanBeDisabled()
    {
        $container = new ContainerBuilder(new ParameterBag(['kernel.debug' => false]));
        (new MercureExtension())->load([
            'mercure' => [
                'hubs' => [
                    'default' => [
                        'url' => 'https://demo.mercure.rocks/hub',
                        'jwt' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.e30.HB0k08BaV8KlLZ3EafCRlTDGbkd9qdznCzJQ_l8ELTU',
                    ],
                ],
                'clear_cookie_on_logout' => false,
            ],
        ], $container);

        $this->assertFalse($container->hasDefinition(ClearSubscriberCookieOnLogoutListener::class));
    }
}

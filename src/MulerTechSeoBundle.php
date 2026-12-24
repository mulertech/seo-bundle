<?php

declare(strict_types=1);

namespace MulerTech\SeoBundle;

use MulerTech\SeoBundle\Controller\LlmsController;
use MulerTech\SeoBundle\Controller\RobotsController;
use MulerTech\SeoBundle\Controller\SitemapController;
use MulerTech\SeoBundle\Controller\SocialCardController;
use MulerTech\SeoBundle\EventListener\IndexPhpRedirectListener;
use MulerTech\SeoBundle\Model\LlmsSectionProviderInterface;
use MulerTech\SeoBundle\Model\SitemapUrlProviderInterface;
use MulerTech\SeoBundle\Model\SocialCardSourceProviderInterface;
use MulerTech\SeoBundle\Service\LlmsService;
use MulerTech\SeoBundle\Service\MetaTagService;
use MulerTech\SeoBundle\Service\SchemaOrgService;
use MulerTech\SeoBundle\Service\SitemapService;
use MulerTech\SeoBundle\Service\SocialCardService;
use MulerTech\SeoBundle\Twig\SeoExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Twig\Extension\AbstractExtension;

use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

final class MulerTechSeoBundle extends AbstractBundle
{
    protected string $extensionAlias = 'mulertech_seo';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('default_image')
                    ->defaultNull()
                    ->info('Default OG/Twitter image. A path is resolved against the host of the current request. Use JPEG or PNG at 1200x630: LinkedIn refuses WebP, and Facebook downgrades to a square thumbnail below 600x315.')
                ->end()
                ->integerNode('default_image_width')
                    ->defaultNull()
                    ->info('Width of default_image. Declared as og:image:width so Facebook can settle on the large card during the first crawl instead of downloading the image to decide.')
                ->end()
                ->integerNode('default_image_height')
                    ->defaultNull()
                    ->info('Height of default_image, declared as og:image:height')
                ->end()
                ->scalarNode('default_image_alt')
                    ->defaultNull()
                    ->info('Alternative text for default_image, declared as og:image:alt and twitter:image:alt')
                ->end()
                ->scalarNode('default_locale')
                    ->defaultValue('fr_FR')
                    ->info('Default og:locale value')
                ->end()
                ->arrayNode('canonical_ignored_parameters')
                    ->scalarPrototype()->end()
                    ->defaultValue(MetaTagService::TRACKING_PARAMETERS)
                    ->info('Query parameters stripped from canonical and og:url. Declaring this key REPLACES the default list, so repeat the defaults you still want. Never list a parameter that changes what the page shows: canonicalising /blog?page=2 to /blog declares page 2 a duplicate of page 1.')
                ->end()
                ->arrayNode('schema_org')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('organization_type')
                            ->defaultValue('LocalBusiness')
                        ->end()
                        ->scalarNode('organization_description')
                            ->defaultValue('')
                        ->end()
                        ->scalarNode('price_range')
                            ->defaultValue('')
                        ->end()
                        ->scalarNode('address_region')
                            ->defaultValue('')
                        ->end()
                        ->scalarNode('logo')
                            ->defaultValue('')
                            ->info('Organization logo, declared as schema.org logo. A path is resolved against the host of the current request. Google reads it for the knowledge panel and ignores a relative URL.')
                        ->end()
                        ->scalarNode('founder_name')
                            ->defaultValue('')
                            ->info('Name of the person who founded the organization, declared as schema.org founder')
                        ->end()
                        ->scalarNode('founder_url')
                            ->defaultValue('')
                            ->info('Page presenting the founder (e.g. /about). It gives the founder an @id shared by the organization, the person block and the articles they author. A path is resolved against the host of the current request.')
                        ->end()
                        ->scalarNode('search_action_path_template')
                            ->defaultValue('')
                            ->info('Path appended to site URL for SearchAction (e.g. /blog?q={search_term_string})')
                        ->end()
                        ->arrayNode('areas_served')
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('type')->isRequired()->end()
                                    ->scalarNode('name')->isRequired()->end()
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('offer_names')
                            ->scalarPrototype()->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('robots')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('disallow_paths')
                            ->scalarPrototype()->end()
                            ->defaultValue(['/admin', '/login'])
                            ->info('Disallow lines of the "*" group, obeyed by every crawler without a group of its own')
                        ->end()
                        ->arrayNode('allow_paths')
                            ->scalarPrototype()->end()
                            ->info('Extra Allow lines for the "*" group, to reopen one path inside a disallowed section. The longest matching rule wins, so Allow: /admin/help survives Disallow: /admin.')
                        ->end()
                        ->arrayNode('groups')
                            ->info('Additional User-agent groups. A crawler obeys the single group matching it best and ignores "*", so a rule aimed at one robot belongs in its own group rather than in disallow_paths.')
                            ->arrayPrototype()
                                ->children()
                                    ->arrayNode('user_agents')
                                        ->scalarPrototype()->end()
                                        ->isRequired()
                                        ->requiresAtLeastOneElement()
                                        ->info('Robot names this group applies to, as they appear in their User-agent header')
                                    ->end()
                                    ->arrayNode('allow')
                                        ->scalarPrototype()->end()
                                    ->end()
                                    ->arrayNode('disallow')
                                        ->scalarPrototype()->end()
                                    ->end()
                                ->end()
                                ->validate()
                                    ->ifTrue(static fn (mixed $group): bool => \is_array($group) && [] === ($group['allow'] ?? []) && [] === ($group['disallow'] ?? []))
                                    ->thenInvalid('A robots group needs at least one allow or disallow path: a group holding no rule leaves its crawler unrestricted, which is already what omitting it does.')
                                ->end()
                                ->validate()
                                    ->ifTrue(static fn (mixed $group): bool => \is_array($group) && \in_array('/', (array) ($group['allow'] ?? []), true) && \in_array('/', (array) ($group['disallow'] ?? []), true))
                                    ->thenInvalid('A robots group holds "/" in both allow and disallow. Equal-length rules tie, the tie goes to the allow, so the group ends up letting its crawler through: drop "/" from disallow to say so plainly, or from allow to shut the crawler out.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (mixed $robots): bool => \is_array($robots) && \in_array('/', (array) ($robots['allow_paths'] ?? []), true) && \in_array('/', (array) ($robots['disallow_paths'] ?? []), true))
                        ->thenInvalid('mulertech_seo.robots holds "/" in both allow_paths and disallow_paths. Equal-length rules tie, the tie goes to the allow, so the site stays crawlable and one of the two keys says nothing: drop "/" from allow_paths to close the site, or from disallow_paths to open it.')
                    ->end()
                ->end()
                ->arrayNode('social_card')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('directory')
                            ->defaultValue('%kernel.project_dir%/var/social-cards')
                            ->info('Where derived cards are written. They are disposable: anything deleted there is rebuilt on the next request')
                        ->end()
                        ->scalarNode('background')
                            ->defaultValue('#FFFFFF')
                            ->info('Colour transparent areas of an illustration are flattened onto, as #RRGGBB. Without it a platform composites them against a colour of its own choosing, usually black')
                            ->validate()
                                ->ifTrue(static fn (mixed $colour): bool => !\is_string($colour) || 1 !== preg_match('/^#[0-9A-Fa-f]{6}$/', $colour))
                                ->thenInvalid('mulertech_seo.social_card.background must be a colour written #RRGGBB, got %s.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('llms')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultTrue()
                            ->info('Serve the /llms.txt route')
                        ->end()
                        ->scalarNode('title')
                            ->defaultNull()
                            ->info('H1 heading; defaults to the company name')
                        ->end()
                        ->scalarNode('summary')
                            ->defaultValue('')
                            ->info('Blockquote summary describing the site')
                        ->end()
                        ->scalarNode('notes')
                            ->defaultValue('')
                            ->info('Optional intro prose below the summary')
                        ->end()
                        ->arrayNode('sections')
                            ->info('Curated link sections keyed by H2 heading')
                            ->useAttributeAsKey('name')
                            ->arrayPrototype()
                                ->children()
                                    ->integerNode('priority')
                                        ->defaultValue(0)
                                        ->info('Higher renders first; providers can interleave via LlmsSection priority')
                                    ->end()
                                    ->arrayNode('links')
                                        ->arrayPrototype()
                                            ->children()
                                                ->scalarNode('url')->isRequired()->end()
                                                ->scalarNode('title')->isRequired()->end()
                                                ->scalarNode('description')->defaultValue('')->end()
                                            ->end()
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(SitemapUrlProviderInterface::class)
            ->addTag('mulertech_seo.sitemap_url_provider');

        $builder->registerForAutoconfiguration(LlmsSectionProviderInterface::class)
            ->addTag('mulertech_seo.llms_section_provider');

        $builder->registerForAutoconfiguration(SocialCardSourceProviderInterface::class)
            ->addTag('mulertech_seo.social_card_source_provider');

        /** @var array<string, mixed> $schemaOrg */
        $schemaOrg = $config['schema_org'];

        /** @var array<string, mixed> $robots */
        $robots = $config['robots'];

        /** @var array<string, mixed> $llms */
        $llms = $config['llms'];

        /** @var array{directory: string, background: string} $socialCard */
        $socialCard = $config['social_card'];

        $container->services()
            ->set('mulertech_seo.meta_tag', MetaTagService::class)
            ->args([
                '$requestStack' => new Reference('request_stack'),
                '$companyInfoProvider' => new Reference(Model\SeoCompanyInfoProviderInterface::class),
                '$defaultImage' => $config['default_image'],
                '$defaultLocale' => $config['default_locale'],
                '$ignoredParameters' => array_values((array) $config['canonical_ignored_parameters']),
                '$defaultImageWidth' => $config['default_image_width'],
                '$defaultImageHeight' => $config['default_image_height'],
                '$defaultImageAlt' => $config['default_image_alt'],
            ]);

        $container->services()
            ->alias(MetaTagService::class, 'mulertech_seo.meta_tag');

        $container->services()
            ->set('mulertech_seo.schema_org', SchemaOrgService::class)
            ->args([
                '$companyInfoProvider' => new Reference(Model\SeoCompanyInfoProviderInterface::class),
                '$requestStack' => new Reference('request_stack'),
                '$organizationDescription' => $schemaOrg['organization_description'],
                '$organizationType' => $schemaOrg['organization_type'],
                '$priceRange' => $schemaOrg['price_range'],
                '$addressRegion' => $schemaOrg['address_region'],
                '$logo' => $schemaOrg['logo'],
                '$founderName' => $schemaOrg['founder_name'],
                '$founderUrl' => $schemaOrg['founder_url'],
                '$areasServed' => $schemaOrg['areas_served'],
                '$offerNames' => $schemaOrg['offer_names'],
                '$searchActionPathTemplate' => $schemaOrg['search_action_path_template'],
                '$ignoredParameters' => array_values((array) $config['canonical_ignored_parameters']),
            ]);

        $container->services()
            ->alias(SchemaOrgService::class, 'mulertech_seo.schema_org');

        $container->services()
            ->set('mulertech_seo.sitemap', SitemapService::class)
            ->args([
                '$urlProviders' => tagged_iterator('mulertech_seo.sitemap_url_provider'),
            ]);

        $container->services()
            ->alias(SitemapService::class, 'mulertech_seo.sitemap');

        $container->services()
            ->set('mulertech_seo.controller.sitemap', SitemapController::class)
            ->args([
                '$sitemapService' => new Reference('mulertech_seo.sitemap'),
            ])
            ->tag('controller.service_arguments');

        $container->services()
            ->alias(SitemapController::class, 'mulertech_seo.controller.sitemap')
            ->public();

        $container->services()
            ->set('mulertech_seo.controller.robots', RobotsController::class)
            ->args([
                '$urlGenerator' => new Reference('router'),
                '$environment' => '%kernel.environment%',
                '$disallowPaths' => $robots['disallow_paths'],
                '$allowPaths' => $robots['allow_paths'],
                '$groups' => $robots['groups'],
            ])
            ->tag('controller.service_arguments');

        $container->services()
            ->alias(RobotsController::class, 'mulertech_seo.controller.robots')
            ->public();

        $container->services()
            ->set('mulertech_seo.llms', LlmsService::class)
            ->args([
                '$companyInfoProvider' => new Reference(Model\SeoCompanyInfoProviderInterface::class),
                '$title' => $llms['title'],
                '$summary' => $llms['summary'],
                '$notes' => $llms['notes'],
                '$staticSections' => $llms['sections'],
                '$sectionProviders' => tagged_iterator('mulertech_seo.llms_section_provider'),
            ]);

        $container->services()
            ->alias(LlmsService::class, 'mulertech_seo.llms');

        $container->services()
            ->set('mulertech_seo.controller.llms', LlmsController::class)
            ->args([
                '$llmsService' => new Reference('mulertech_seo.llms'),
                '$enabled' => $llms['enabled'],
            ])
            ->tag('controller.service_arguments');

        $container->services()
            ->alias(LlmsController::class, 'mulertech_seo.controller.llms')
            ->public();

        $container->services()
            ->set('mulertech_seo.social_card', SocialCardService::class)
            ->args([
                '$providers' => tagged_iterator('mulertech_seo.social_card_source_provider'),
                '$urlGenerator' => new Reference('router'),
                '$logger' => new Reference('logger'),
                '$directory' => $socialCard['directory'],
                '$background' => (int) hexdec(substr($socialCard['background'], 1)),
            ]);

        $container->services()
            ->alias(SocialCardService::class, 'mulertech_seo.social_card');

        $container->services()
            ->set('mulertech_seo.controller.social_card', SocialCardController::class)
            ->args([
                '$socialCardService' => new Reference('mulertech_seo.social_card'),
                '$defaultImage' => $config['default_image'],
            ])
            ->tag('controller.service_arguments');

        $container->services()
            ->alias(SocialCardController::class, 'mulertech_seo.controller.social_card')
            ->public();

        // Ahead of the router and the firewall: neither has anything to say about an address that
        // only repeats another.
        $container->services()
            ->set('mulertech_seo.index_php_redirect', IndexPhpRedirectListener::class)
            ->args([
                '$environment' => '%kernel.environment%',
            ])
            ->tag('kernel.event_listener', ['event' => 'kernel.request', 'priority' => 5000]);

        if (class_exists(AbstractExtension::class)) {
            $container->services()
                ->set('mulertech_seo.twig_extension', SeoExtension::class)
                ->args([
                    '$schemaOrgService' => new Reference('mulertech_seo.schema_org'),
                    '$requestStack' => new Reference('request_stack'),
                    '$ignoredParameters' => array_values((array) $config['canonical_ignored_parameters']),
                ])
                ->tag('twig.extension');
        }
    }

    public function loadRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__.'/../config/routes.yaml');
    }
}

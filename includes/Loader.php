<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;
use Tomevexa\BookCatalog\Admin\Admin;
use Tomevexa\BookCatalog\Admin\ProductInfo;
use Tomevexa\BookCatalog\Affiliate\Amazon;
use Tomevexa\BookCatalog\Affiliate\IbsButton;
use Tomevexa\BookCatalog\API\AmazonCreators;
use Tomevexa\BookCatalog\API\PublicBooks;
use Tomevexa\BookCatalog\Books\Repository;
use Tomevexa\BookCatalog\Books\IdentifierRegistry;
use Tomevexa\BookCatalog\Admin\IdentifierPage;
use Tomevexa\BookCatalog\SEO\BookSeo;
use Tomevexa\BookCatalog\Books\LegacyImporter;
use Tomevexa\BookCatalog\Books\ImportQueue;
use Tomevexa\BookCatalog\Books\CoverManager;
use Tomevexa\BookCatalog\CPT\BookPostType;
use Tomevexa\BookCatalog\CPT\MetaBoxes;
use Tomevexa\BookCatalog\CPT\Taxonomies;
use Tomevexa\BookCatalog\CPT\AuthorProfiles;
use Tomevexa\BookCatalog\Cron\NewReleases;
use Tomevexa\BookCatalog\Shortcodes\Books;
use Tomevexa\BookCatalog\Blocks\LibraryBlocks;
use Tomevexa\BookCatalog\Multisite;
defined('ABSPATH') || exit;

final class Loader
{
    public function __construct(private Config $config, private Cache $cache, private Logger $logger) {}
    public function register(): void
    {
        (new Multisite())->register();
        add_action('init', [new BookPostType(), 'register'], 5);
        add_action('init', [new Taxonomies(), 'register'], 6);
        add_action('init', static function (): void {
            if ((string) get_option('tomevexa_version', '') !== TOMEVEXA_VERSION) {
                SearchPages::create();
                $settings = (array) get_option(Config::OPTION_NAME, []);
                unset($settings['ibs_enabled'], $settings['ibs_button_label'], $settings['amazon_scraper_enabled'], $settings['amazon_scraper_path']);
                update_option(Config::OPTION_NAME, $settings, false);
                delete_post_meta_by_key('_tomevexa_ibs_product_id');
                update_option('tomevexa_version', TOMEVEXA_VERSION, false);
                flush_rewrite_rules(false);
            }
        }, 20);
        (new MetaBoxes())->register();
        (new AuthorProfiles())->register();
        $api = new AmazonCreators($this->config, $this->cache, $this->logger);
        $coverManager = new CoverManager();
        $repository = new Repository($this->config, $coverManager);
        $publicBooks = new PublicBooks($this->config);
        $registry = new IdentifierRegistry();
        $registry->register();
        (new BookSeo())->register();
        $importQueue = new ImportQueue($this->config, $api, $publicBooks, $repository);
        $importQueue->register();
        $legacyImporter = new LegacyImporter($repository);
        $newReleases = new NewReleases($this->config, $api, $repository, $this->logger);
        $newReleases->register();
        // Site-specific administration must not be bootstrapped in Network Admin.
        if (is_admin() && !is_network_admin()) {
            (new Admin($this->config, $api, $publicBooks, $repository, $newReleases, $legacyImporter, $importQueue, $coverManager))->register();
            (new ProductInfo())->register();
            (new IdentifierPage($registry, $this->config, $publicBooks))->register();
        }
        $amazon = new Amazon($this->config);
        $ibs = new IbsButton();
        (new Books($this->config, $amazon, $ibs))->register();
        (new LibraryBlocks($this->config))->register();
        add_filter('the_content', [$amazon, 'appendToSingle']);
        add_filter('the_content', [$ibs, 'appendToSingle'], 11);
        add_action('wp_enqueue_scripts', static function (): void {
            wp_register_style('tomevexa-book-catalog', TOMEVEXA_PLUGIN_URL . 'assets/css/tomevexa-book-catalog.css', [], TOMEVEXA_VERSION);
        });
    }
}

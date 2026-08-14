<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Cron;

use Tomevexa\BookCatalog\API\AmazonCreators;
use Tomevexa\BookCatalog\Books\Repository;
use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\Logger;

defined('ABSPATH') || exit;

final class NewReleases
{
    public const HOOK = 'tomevexa_daily_new_releases';
    public const LAST_RUN_OPTION = 'tomevexa_new_releases_last_run';
    private const SCHEDULE_VERSION_OPTION = 'tomevexa_cron_schedule_version';
    private const SCHEDULE_VERSION = '2.9.0-midnight-noon';
    private const SLOT_MIDNIGHT = 'midnight';
    private const SLOT_NOON = 'noon';

    public function __construct(
        private Config $config,
        private AmazonCreators $api,
        private Repository $repository,
        private Logger $logger
    ) {}

    public function register(): void
    {
        add_action(self::HOOK, [$this, 'run'], 10, 1);
        add_action('init', [$this, 'ensureScheduled']);
        add_action('update_option_' . Config::OPTION_NAME, [$this, 'settingsUpdated'], 10, 2);
    }

    public function ensureScheduled(): void
    {
        if (!$this->config->newReleasesEnabled()) {
            self::unschedule();
            return;
        }

        $needsMigration = get_option(self::SCHEDULE_VERSION_OPTION, '') !== self::SCHEDULE_VERSION;
        if ($needsMigration) self::unschedule();

        self::schedule();
        if ($needsMigration) update_option(self::SCHEDULE_VERSION_OPTION, self::SCHEDULE_VERSION, false);
    }

    public function settingsUpdated(mixed $oldValue, mixed $newValue): void
    {
        $old = is_array($oldValue) ? $oldValue : [];
        $new = is_array($newValue) ? $newValue : [];
        $wasEnabled = !empty($old['new_releases_enabled']);
        $isEnabled = !empty($new['new_releases_enabled']);

        if ($wasEnabled !== $isEnabled) {
            self::unschedule();
            if ($isEnabled) {
                self::schedule();
                update_option(self::SCHEDULE_VERSION_OPTION, self::SCHEDULE_VERSION, false);
            }
        }
    }

    public function run(string $slot = ''): void
    {
        $started = current_time('mysql');
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $sources = ['amazon' => 0];

        if ($this->config->amazonApiConfigured()) {
            $books = $this->api->findNewReleases(
                $this->config->newReleasesQuery(),
                $this->config->newReleasesLimit(),
                $this->config->newReleasesLanguage()
            );
            $this->importBooks($books, 'amazon', $imported, $updated, $skipped, $errors, $sources);
        } else {
            $errors[] = __('Amazon non configurato: sincronizzazione saltata.', 'tomevexa-book-catalog');
        }


        $summary = [
            'slot' => sanitize_key($slot),
            'started_at' => $started,
            'finished_at' => current_time('mysql'),
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'sources' => $sources,
            'errors' => array_slice(array_values(array_unique($errors)), 0, 10),
        ];
        update_option(self::LAST_RUN_OPTION, $summary, false);
        $this->logger->info('Sincronizzazione automatica Amazon completata', $summary);
    }

    private function importBooks(array|\WP_Error $books, string $source, int &$imported, int &$updated, int &$skipped, array &$errors, array &$sources): void
    {
        if (is_wp_error($books)) {
            $errors[] = $books->get_error_message();
            return;
        }

        foreach ($books as $book) {
            $result = $this->repository->importWithStatus($book);
            if (is_wp_error($result)) {
                if ($result->get_error_code() === 'book_exists') $skipped++;
                else $errors[] = $result->get_error_message();
                continue;
            }
            $sources[$source]++;
            !empty($result['created']) ? $imported++ : $updated++;
        }
    }

    public static function schedule(): void
    {
        if (!wp_next_scheduled(self::HOOK, [self::SLOT_MIDNIGHT])) {
            wp_schedule_event(self::nextBoundaryTimestamp(0), 'daily', self::HOOK, [self::SLOT_MIDNIGHT]);
        }
        if (!wp_next_scheduled(self::HOOK, [self::SLOT_NOON])) {
            wp_schedule_event(self::nextBoundaryTimestamp(12), 'daily', self::HOOK, [self::SLOT_NOON]);
        }
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    private static function nextBoundaryTimestamp(int $hour): int
    {
        $now = new \DateTimeImmutable('now', wp_timezone());
        $next = $now->setTime($hour, 0, 0);
        if ($next <= $now) $next = $next->modify('+1 day');
        return $next->getTimestamp();
    }
}

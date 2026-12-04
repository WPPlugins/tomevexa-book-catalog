<?php
/**
 * Tomevexa Book Catalog uninstall routine.
 *
 * Keeps books, author terms, taxonomies, and their metadata. Removes only
 * plugin settings, technical state, scheduled events, and temporary data.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

/**
 * Remove Tomevexa Book Catalog technical data for the current site.
 */
function tomevexa_book_catalog_uninstall_site(): void
{
    global $wpdb;

    wp_clear_scheduled_hook('tomevexa_daily_new_releases');
    wp_clear_scheduled_hook('tomevexa_process_import_job');

    $option_names = [
        'tomevexa_settings',
        'tomevexa_version',
        'tomevexa_multisite_ready',
        'tomevexa_setup_completed',
        'tomevexa_new_releases_last_run',
        'tomevexa_cron_schedule_version',
        'tomevexa_import_history',
        'tomevexa_debug',
    ];

    foreach ($option_names as $option_name) {
        delete_option($option_name);
    }

    delete_transient('tomevexa_activation_redirect');
    delete_transient('tomevexa_amazon_creators_token');
    // Remove only the new derived index, not original bibliographic metadata.
    delete_post_meta_by_key('_tomevexa_identity_fingerprint');
    delete_post_meta_by_key('_tomevexa_identity_index_version');

    // Import jobs and locks use generated suffixes, so remove only matching
    // technical rows. Book posts and taxonomy data are deliberately preserved.
    $option_prefixes = [
        $wpdb->esc_like('_transient_tomevexa_gb_v2_') . '%',
        $wpdb->esc_like('_transient_timeout_tomevexa_gb_v2_') . '%',
        $wpdb->esc_like('_transient_tomevexa_ol_description_v1_') . '%',
        $wpdb->esc_like('_transient_timeout_tomevexa_ol_description_v1_') . '%',
        $wpdb->esc_like('_transient_tomevexa_identity_notice_') . '%',
        $wpdb->esc_like('_transient_timeout_tomevexa_identity_notice_') . '%',
        $wpdb->esc_like('_transient_tomevexa_import_lock_') . '%',
        $wpdb->esc_like('_transient_timeout_tomevexa_import_lock_') . '%',
        $wpdb->esc_like('_transient_tomevexa_amazon_batch_') . '%',
        $wpdb->esc_like('_transient_timeout_tomevexa_amazon_batch_') . '%',
        $wpdb->esc_like('tomevexa_import_job_') . '%',
    ];

    foreach ($option_prefixes as $option_prefix) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup query; results are not read or cacheable.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $option_prefix
            )
        );
    }
}

if (is_multisite()) {
    $tomevexa_site_ids = get_sites(['fields' => 'ids', 'number' => 0]);
    foreach ($tomevexa_site_ids as $tomevexa_site_id) {
        switch_to_blog((int) $tomevexa_site_id);
        tomevexa_book_catalog_uninstall_site();
        restore_current_blog();
    }
    delete_site_option('tomevexa_network_version');
} else {
    tomevexa_book_catalog_uninstall_site();
}

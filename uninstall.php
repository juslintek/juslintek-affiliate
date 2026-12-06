<?php
/**
 * Uninstall juslintek-affiliate.
 *
 * Removes all plugin options, transients, affiliate/referral CPT posts, and post meta cleanly on SQLite and MySQL.
 */

defined('ABSPATH') || exit;
defined('WP_UNINSTALL_PLUGIN') || exit;

global $wpdb;

// Remove plugin options and transients (current and legacy prefixes) with SQLite/MySQL-safe ESCAPE.
$juslintek_affiliate_like            = static fn (string $prefix): string => str_replace(['!', '_', '%'], ['!!', '!_', '!%'], $prefix) . '%';
$juslintek_affiliate_option_prefixes = ['juslintek_affiliate_', 'gratis_affiliate_'];
foreach ($juslintek_affiliate_option_prefixes as $juslintek_affiliate_prefix) {
    $juslintek_affiliate_like_opt     = $juslintek_affiliate_like($juslintek_affiliate_prefix);
    $juslintek_affiliate_like_trans   = $juslintek_affiliate_like('_transient_' . $juslintek_affiliate_prefix);
    $juslintek_affiliate_like_timeout = $juslintek_affiliate_like('_transient_timeout_' . $juslintek_affiliate_prefix);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s ESCAPE '!' OR option_name LIKE %s ESCAPE '!' OR option_name LIKE %s ESCAPE '!'",
            $juslintek_affiliate_like_opt,
            $juslintek_affiliate_like_trans,
            $juslintek_affiliate_like_timeout
        )
    );
}

// Remove affiliate and referral CPT posts (current and legacy) plus orphaned post meta / term relationships.
$juslintek_affiliate_post_types = ['jltek_affiliate', 'jltek_referral', 'gratis_affiliate', 'gratis_referral'];
foreach ($juslintek_affiliate_post_types as $juslintek_affiliate_cpt) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->delete($wpdb->posts, ['post_type' => $juslintek_affiliate_cpt], ['%s']);
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE post_id NOT IN (SELECT ID FROM {$wpdb->posts})");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query("DELETE FROM {$wpdb->term_relationships} WHERE object_id NOT IN (SELECT ID FROM {$wpdb->posts})");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ESCAPE '!'",
        $juslintek_affiliate_like('_juslintek_affiliate_')
    )
);

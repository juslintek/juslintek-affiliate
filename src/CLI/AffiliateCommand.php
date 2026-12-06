<?php declare(strict_types=1);

namespace Juslintek\Affiliate\CLI;

use Juslintek\Affiliate\AffiliateSystem;

defined('ABSPATH') || exit;

/**
 * WP-CLI commands for Juslintek Affiliate.
 */
final class AffiliateCommand {

    /**
     * List affiliates.
     *
     * @when after_wp_load
     */
    public function list($args, $assoc_args): void {
        unset($args, $assoc_args);
        $affiliates = get_posts([
            'post_type'   => AffiliateSystem::CPT_AFFILIATE,
            // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- bounded CLI listing.
            'numberposts' => 500,
        ]);
        if (empty($affiliates)) {
            \WP_CLI::log('No affiliates.');
            return;
        }
        $rows = array_map(static fn($a) => [
            'ID'     => $a->ID,
            'Name'   => $a->post_title,
            'Code'   => get_post_meta($a->ID, AffiliateSystem::META_REF_CODE, true),
            'Rate'   => (((float) get_post_meta($a->ID, AffiliateSystem::META_COMMISSION_RATE, true)) * 100) . '%',
            'Earned' => number_format((float) get_post_meta($a->ID, AffiliateSystem::META_TOTAL_EARNED, true), 2),
            'Status' => get_post_meta($a->ID, AffiliateSystem::META_STATUS, true) ?: 'active',
        ], $affiliates);
        \WP_CLI\Utils\format_items('table', $rows, ['ID', 'Name', 'Code', 'Rate', 'Earned', 'Status']);
    }

    /**
     * Create an affiliate.
     *
     * <user_id>
     * : WordPress user ID.
     *
     * [--rate=<rate>]
     * : Commission rate (0.1 = 10%).
     *
     * @when after_wp_load
     */
    public function create($args, $assoc_args): void {
        $rate = isset($assoc_args['rate']) ? (float) $assoc_args['rate'] : 0.0;
        $id   = AffiliateSystem::createAffiliate(absint($args[0] ?? 0), $rate);
        if ($id === 0) {
            \WP_CLI::error('User not found or affiliate could not be created.');
        }
        $code = get_post_meta($id, AffiliateSystem::META_REF_CODE, true);
        \WP_CLI::success("Affiliate #{$id} created. Ref code: {$code}");
        \WP_CLI::log('Referral URL: ' . home_url("?ref={$code}"));
    }
}

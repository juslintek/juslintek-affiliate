<?php declare(strict_types=1);

namespace Juslintek\Affiliate;

defined('ABSPATH') || exit;

/**
 * Affiliate + referral CPTs, click tracking and commission recording.
 */
final class AffiliateSystem {

    public const CPT_AFFILIATE = 'jltek_affiliate';
    public const CPT_REFERRAL  = 'jltek_referral';

    public const META_USER_ID         = '_juslintek_affiliate_user_id';
    public const META_REF_CODE        = '_juslintek_affiliate_ref_code';
    public const META_COMMISSION_RATE = '_juslintek_affiliate_commission_rate';
    public const META_TOTAL_EARNED    = '_juslintek_affiliate_total_earned';
    public const META_STATUS          = '_juslintek_affiliate_status';

    public const META_AFFILIATE_ID = '_juslintek_affiliate_id';
    public const META_AMOUNT       = '_juslintek_affiliate_amount';
    public const META_PRODUCT_ID   = '_juslintek_affiliate_product_id';

    private const COOKIE        = 'juslintek_ref';
    private const LEGACY_COOKIE = 'gratis_ref';

    /** Register CPTs, meta and tracking hooks. */
    public static function register(): void {
        register_post_type(self::CPT_AFFILIATE, [
            'labels'       => [
                'name'          => __('Affiliates', 'juslintek-affiliate'),
                'singular_name' => __('Affiliate', 'juslintek-affiliate'),
            ],
            'public'       => false,
            'show_ui'      => true,
            'show_in_rest' => false,
            'menu_icon'    => 'dashicons-money-alt',
            'supports'     => ['title', 'custom-fields'],
        ]);
        register_post_type(self::CPT_REFERRAL, [
            'labels'       => [
                'name'          => __('Referrals', 'juslintek-affiliate'),
                'singular_name' => __('Referral', 'juslintek-affiliate'),
            ],
            'public'       => false,
            'show_ui'      => true,
            'show_in_rest' => false,
            'show_in_menu' => 'edit.php?post_type=' . self::CPT_AFFILIATE,
        ]);

        $auth_callback = static function ($allowed = false, string $meta_key = '', $object_id = 0): bool {
            unset($allowed, $meta_key);
            $post_id = (int) $object_id;
            return $post_id > 0 ? current_user_can('edit_post', $post_id) : current_user_can('edit_posts');
        };

        $affiliate_meta = [
            self::META_USER_ID         => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            self::META_REF_CODE        => ['type' => 'string', 'sanitize_callback' => 'sanitize_key'],
            self::META_COMMISSION_RATE => ['type' => 'number', 'sanitize_callback' => [Settings::class, 'sanitize_rate']],
            self::META_TOTAL_EARNED    => ['type' => 'number', 'sanitize_callback' => [Settings::class, 'sanitize_money']],
            self::META_STATUS          => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
        ];

        foreach ($affiliate_meta as $key => $schema) {
            register_post_meta(self::CPT_AFFILIATE, $key, [
                'type'              => $schema['type'],
                'single'            => true,
                'show_in_rest'      => false,
                'sanitize_callback' => $schema['sanitize_callback'],
                'auth_callback'     => $auth_callback,
            ]);
        }

        $referral_meta = [
            self::META_AFFILIATE_ID => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            self::META_AMOUNT       => ['type' => 'number', 'sanitize_callback' => [Settings::class, 'sanitize_money']],
            self::META_PRODUCT_ID   => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            self::META_STATUS       => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
        ];

        foreach ($referral_meta as $key => $schema) {
            register_post_meta(self::CPT_REFERRAL, $key, [
                'type'              => $schema['type'],
                'single'            => true,
                'show_in_rest'      => false,
                'sanitize_callback' => $schema['sanitize_callback'],
                'auth_callback'     => $auth_callback,
            ]);
        }

        add_action('template_redirect', [__CLASS__, 'trackClick']);
        add_action('juslintek_commerce_order_completed', [__CLASS__, 'recordCommission'], 10, 2);
    }

    /** Look up an affiliate post by its referral code. */
    public static function findByRefCode(string $code): ?\WP_Post {
        $code = sanitize_key($code);
        if ($code === '') {
            return null;
        }
        $found = get_posts([
            'post_type'   => self::CPT_AFFILIATE,
            'numberposts' => 1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- ref-code lookup is the intended query.
            'meta_key'    => self::META_REF_CODE,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- ref-code lookup is the intended query.
            'meta_value'  => $code,
        ]);
        return $found ? $found[0] : null;
    }

    /** Drop a referral cookie when a valid ?ref= code is present. */
    public static function trackClick(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public referral link, read-only lookup.
        $ref = isset($_GET['ref']) ? sanitize_key(wp_unslash($_GET['ref'])) : '';
        if ($ref === '') {
            return;
        }
        if (self::findByRefCode($ref) instanceof \WP_Post) {
            $days = Settings::cookieDays();
            setcookie(self::COOKIE, $ref, [
                'expires'  => time() + ($days * DAY_IN_SECONDS),
                'path'     => defined('COOKIEPATH') ? COOKIEPATH : '/',
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    /** Record a pending commission for the cookied affiliate on order completion. */
    public static function recordCommission(int $productId, array $session): void {
        if (isset($_COOKIE[self::COOKIE])) {
            $ref = sanitize_key(wp_unslash($_COOKIE[self::COOKIE]));
        } elseif (isset($_COOKIE[self::LEGACY_COOKIE])) {
            $ref = sanitize_key(wp_unslash($_COOKIE[self::LEGACY_COOKIE]));
        } else {
            $ref = '';
        }
        if ($ref === '') {
            return;
        }
        $aff = self::findByRefCode($ref);
        if (! $aff instanceof \WP_Post) {
            return;
        }

        $rate   = (float) get_post_meta($aff->ID, self::META_COMMISSION_RATE, true);
        $rate   = $rate > 0 ? $rate : Settings::defaultRate();
        $amount = (((float) ($session['amount_total'] ?? 0)) / 100) * $rate;

        wp_insert_post([
            'post_type'   => self::CPT_REFERRAL,
            'post_status' => 'publish',
            'post_title'  => sprintf('Referral #%d - %s', $aff->ID, number_format($amount, 2)),
            'meta_input'  => [
                self::META_AFFILIATE_ID => $aff->ID,
                self::META_AMOUNT       => $amount,
                self::META_PRODUCT_ID   => $productId,
                self::META_STATUS       => 'pending',
            ],
        ]);

        $total = (float) get_post_meta($aff->ID, self::META_TOTAL_EARNED, true) + $amount;
        update_post_meta($aff->ID, self::META_TOTAL_EARNED, $total);
    }

    /** Create an affiliate for a WordPress user; returns the post ID. */
    public static function createAffiliate(int $userId, float $rate): int {
        $user = get_userdata($userId);
        if (! $user) {
            return 0;
        }
        $ref_code = substr(md5($user->user_email . wp_rand()), 0, 8);
        $id       = wp_insert_post([
            'post_type'   => self::CPT_AFFILIATE,
            'post_title'  => $user->display_name,
            'post_status' => 'publish',
            'meta_input'  => [
                self::META_USER_ID         => $user->ID,
                self::META_REF_CODE        => $ref_code,
                self::META_COMMISSION_RATE => $rate > 0 ? $rate : Settings::defaultRate(),
                self::META_TOTAL_EARNED    => 0,
                self::META_STATUS          => 'active',
            ],
        ]);
        return is_wp_error($id) ? 0 : (int) $id;
    }
}

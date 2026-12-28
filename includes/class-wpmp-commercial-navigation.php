<?php
defined('ABSPATH') || exit;

/**
 * Resolve the upgrade destination without requiring optional SDK telemetry.
 * Native in-admin pages are not registered when an installation has opted out.
 */
function wpmp_commercial_destination($fs) {
    if ($fs->is_premium() && $fs->can_use_premium_code()) {
        return array(admin_url('upload.php?page=media-purge-pro'), __('Open site media audit','media-purge'));
    }
    if ($fs->is_on()) {
        if ($fs->is_premium() || $fs->is_paying()) {
            return array($fs->get_account_url(), __('Manage or download Pro','media-purge'));
        }
        return array($fs->get_upgrade_url(), __('See Pro plans','media-purge'));
    }
    if ($fs->is_premium()) {
        // Let the SDK handle explicit activation; don't request optional tracking ourselves.
        return array($fs->get_activation_url(), __('Activate Pro license','media-purge'));
    }
    // Hosted Freemius checkout accepts a direct purchase without installing or
    // connecting the SDK. No WordPress user, site or tracking data is appended.
    // The purchaser receives the licensed download and activation instructions.
    return array('https://checkout.freemius.com/product/51336/plan/91445/', __('See Pro plans','media-purge'));
}

function wpmp_commercial_overview_url() {
    return admin_url('upload.php?page=media-purge-pro-overview');
}
function wpmp_commercial_init() {
    add_action('admin_menu', static function() {
        if (!is_multisite()) {
            add_media_page(__('Media Purge Pro details','media-purge'), __('Media Purge – Pro details','media-purge'), 'manage_options', 'media-purge-pro-overview', 'wpmp_commercial_overview_page');
        }
    });
}
function wpmp_commercial_header_link() {
    if (!current_user_can('manage_options') || is_multisite() || !wpmp_fs()) return;
    $fs=wpmp_fs();
    $active=$fs->is_premium() && $fs->can_use_premium_code();
    list($url,$label)=$active?wpmp_commercial_destination($fs):array(wpmp_commercial_overview_url(),__('Compare Free & Pro','media-purge'));
    echo '<a class="button" href="'.esc_url($url).'">'.esc_html($label).'</a>';
}
function wpmp_commercial_overview_page() {
    if (!current_user_can('manage_options') || is_multisite() || !wpmp_fs()) return;
    $fs=wpmp_fs(); list($url,$label)=wpmp_commercial_destination($fs);
    ?>
    <div class="wrap" style="max-width:960px">
        <h1><?php esc_html_e('Is Media Purge Pro right for your site?','media-purge'); ?></h1>
        <p><?php esc_html_e('If you only need to clean up your Media Library, stay with Free. Pro helps when old files are left on disk after a redesign, migration or store cleanup, or when ACF fields make media usage harder to understand.','media-purge'); ?></p>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:16px;margin:24px 0">
            <div style="background:#fff;border:1px solid #dcdcde;padding:20px;border-radius:8px">
                <h2><?php esc_html_e('Free — clean your Media Library','media-purge'); ?></h2>
                <ul style="list-style:disc;padding-left:20px">
                    <li><?php esc_html_e('Unlimited scans for unused Media Library items.','media-purge'); ?></li>
                    <li><?php esc_html_e('Preview, keep, trash and restore items before permanent deletion.','media-purge'); ?></li>
                    <li><?php esc_html_e('Existing supported integrations, exact duplicate checks and CSV export.','media-purge'); ?></li>
                </ul>
                <p><?php esc_html_e('No subscription needed. All existing Free tools remain available.','media-purge'); ?></p>
                <a href="<?php echo esc_url(admin_url('upload.php?page=media-purge')); ?>" class="button"><?php esc_html_e('Use Free cleanup','media-purge'); ?></a>
            </div>
            <div style="background:#fff;border:1px solid #2271b1;padding:20px;border-radius:8px">
                <h2><?php esc_html_e('Pro — investigate the files Free cannot see','media-purge'); ?></h2>
                <ul style="list-style:disc;padding-left:20px">
                    <li><?php esc_html_e('Find files outside the Media Library and possible old resized image copies in standard local uploads.','media-purge'); ?></li>
                    <li><?php esc_html_e('Review the largest candidates first, with reasons and an exportable report.','media-purge'); ?></li>
                    <li><?php esc_html_e('See where media is used in supported ACF image and file fields, including supported WooCommerce product attribute fields.','media-purge'); ?></li>
                    <li><?php esc_html_e('On supported hosting, move up to 10 individually reviewed eligible images at a time to private recovery. Restore them if needed.','media-purge'); ?></li>
                </ul>
                <p><?php esc_html_e('Annual plans are shown at checkout. Includes updates and email support while licensed.','media-purge'); ?></p>
                <a href="<?php echo esc_url($url); ?>" class="button button-primary"><?php echo esc_html($label); ?></a>
            </div>
        </div>
        <h2><?php esc_html_e('What to know before you move files','media-purge'); ?></h2>
        <p><?php esc_html_e('Candidates are not proven unused. Pro cannot see every external or dynamic reference. Back up first and review references. Moving a file makes its old URL inactive but keeps a recovery copy on disk for at least 14 days; it does not immediately reclaim storage. Private local storage is required; multisite and offloaded storage are not supported for file moves. No automatic deletion.','media-purge'); ?></p>
        <p><a href="https://getmediapurge.com/contact/" target="_blank" rel="noopener"><?php esc_html_e('Ask whether Pro fits your site','media-purge'); ?></a></p>
    </div>
    <?php
}
function wpmp_commercial_navigation() {
    if (!current_user_can('manage_options') || is_multisite()) return;
    $fs = wpmp_fs();
    if (!$fs) return;
    $active=$fs->is_premium() && $fs->can_use_premium_code();
    list($url,$label)=$active?wpmp_commercial_destination($fs):array(wpmp_commercial_overview_url(),__('Compare Free & Pro','media-purge'));
    ?>
    <div style="margin:16px 0;padding:16px;border:1px solid #dcdcde;border-radius:6px;background:#fff;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
        <div><strong><?php esc_html_e('Old files outside your Media Library?','media-purge'); ?></strong>
        <p style="margin:5px 0 0"><?php esc_html_e('Pro helps investigate files left by migrations, redesigns and old image sizes, and shows supported ACF media references. Free already covers the usual Media Library cleanup.','media-purge'); ?></p>
        <?php if (get_option(WPMP_Quarantine_Recovery::FLAG)==='1') : ?>
            <p><a href="<?php echo esc_url(WPMP_Quarantine_Recovery::url()); ?>"><?php esc_html_e('File recovery','media-purge'); ?></a></p>
        <?php endif; ?></div>
        <a class="button" href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
    </div>
    <?php
}

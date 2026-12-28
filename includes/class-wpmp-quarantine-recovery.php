<?php
defined('ABSPATH') || exit;

/**
 * Safety-only recovery for previously quarantined files. No entry creation,
 * quarantine or permanent removal is provided by this shared Free module.
 * Keep this class and its ledger available after downgrade/expiry.
 */
final class WPMP_Quarantine_Recovery {
    const FLAG = 'wpmp_quarantine_initialized';
    const PAGE = 'media-purge-file-recovery';

    public static function table($suffix) {
        global $wpdb;
        return $wpdb->prefix . 'wpmp_quarantine_' . $suffix;
    }

    public static function init() {
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_wpmp_quarantine_restore',array(__CLASS__,'restore_request'));
        add_action('admin_post_wpmp_quarantine_download',array(__CLASS__,'download_request'));
    }

    public static function install() {
        global $wpdb;
        if (get_option(self::FLAG) === '1') return;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $items=self::table('items'); $events=self::table('events');
        $collation=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $items (
            id char(32) NOT NULL,
            relative_path text NOT NULL,
            upload_root_hash char(64) NOT NULL,
            storage_root_hash char(64) NOT NULL,
            digest char(64) NOT NULL,
            bytes bigint unsigned NOT NULL,
            created bigint unsigned NOT NULL,
            actor bigint unsigned NOT NULL,
            PRIMARY KEY  (id),
            KEY created (created)
        ) $collation;");
        dbDelta("CREATE TABLE $events (
            seq bigint unsigned NOT NULL AUTO_INCREMENT,
            item_id char(32) NOT NULL,
            event varchar(32) NOT NULL,
            recorded bigint unsigned NOT NULL,
            actor bigint unsigned NOT NULL,
            PRIMARY KEY  (seq),
            KEY item_seq (item_id,seq)
        ) $collation;");
        foreach(array($items,$events) as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table) throw new RuntimeException('Recovery ledger unavailable.');
        }
        update_option(self::FLAG,'1',false);
        if (get_option(self::FLAG)!=='1') throw new RuntimeException('Recovery ledger could not be initialized.');
    }

    public static function exclusive($callback) {
        global $wpdb;
        $name='wpmp_q_'.substr(hash('sha256',DB_NAME.':'.$wpdb->prefix),0,40);
        if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$name))!=='1') throw new RuntimeException('Recovery is busy.');
        try { return $callback(); }
        finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name)); }
    }

    public static function uploads() {
        $u=wp_get_upload_dir();
        if (!empty($u['error']) || empty($u['basedir']) || is_link($u['basedir'])) throw new RuntimeException('Uploads unavailable.');
        $r=realpath($u['basedir']);
        if (!$r || !is_dir($r)) throw new RuntimeException('Uploads unavailable.');
        return rtrim(str_replace('\\','/',$r),'/');
    }

    private static function under($path,$base) {
        return $path===$base || strpos($path,$base.'/')===0;
    }

    // Require a private canonical directory outside both WordPress and web root.
    // If DOCUMENT_ROOT is unavailable, the host operator must configure a
    // suitable absolute path via WPMP_QUARANTINE_DIR (not a dashboard input).
    public static function storage($create=false) {
        $wp=realpath(ABSPATH);
        $doc=!empty($_SERVER['DOCUMENT_ROOT'])?realpath($_SERVER['DOCUMENT_ROOT']):false;
        if (!$wp) throw new RuntimeException('WordPress path unavailable.');
        $wp=rtrim(str_replace('\\','/',$wp),'/');
        $doc=$doc?rtrim(str_replace('\\','/',$doc),'/'):false;
        if (defined('WPMP_QUARANTINE_DIR') && is_string(WPMP_QUARANTINE_DIR)) {
            $candidate=rtrim(WPMP_QUARANTINE_DIR,'/');
        } elseif ($doc && self::under($wp,$doc)) {
            $candidate=dirname($doc).'/.media-purge-quarantine-'.substr(hash('sha256',$wp),0,20);
        } else {
            throw new RuntimeException('Ask your host to configure a private quarantine directory outside the document root.');
        }
        $parent=realpath(dirname($candidate));
        if (!$parent || str_replace('\\','/',$parent)!==dirname($candidate) || !preg_match('/^[A-Za-z0-9._-]+$/D',basename($candidate)) || is_link($candidate)) throw new RuntimeException('Private directory is not canonical.');
        if (self::under($candidate,$wp) || ($doc && self::under($candidate,$doc)) || self::under($candidate,self::uploads())) throw new RuntimeException('Quarantine must be outside the web and uploads directories.');
        if (!is_dir($candidate) && $create) {
            if (!@mkdir($candidate,0700) && !is_dir($candidate)) throw new RuntimeException('Private directory cannot be created.');
        }
        if (!is_dir($candidate) || realpath($candidate)!==$candidate || is_link($candidate)) throw new RuntimeException('Private directory unavailable.');
        $perms=@fileperms($candidate);
        if ($perms===false || ($perms & 0077)!==0 || !is_readable($candidate) || !is_writable($candidate)) throw new RuntimeException('Private directory must be owner-only and writable.');
        return $candidate;
    }

    // Only ordinary ASCII raster paths under conventional uploads directories.
    public static function destination($relative) {
        if (!is_string($relative) || strlen($relative)>512 || !preg_match('#^(?:(?:19[0-9]{2}|20[0-9]{2})/(?:0[1-9]|1[0-2])/)?[A-Za-z0-9][A-Za-z0-9._ -]*\.(?:jpe?g|png|gif|webp)$#iD',$relative) || strpos($relative,'..')!==false) throw new RuntimeException('Unsupported recovery path.');
        $root=self::uploads();
        $p=$root.'/'.$relative;
        $parent=dirname($p);
        if (realpath($parent)!==$parent || is_link($parent) || is_link($p)) throw new RuntimeException('Original directory changed or is linked.');
        return $p;
    }

    public static function item($id) {
        global $wpdb;
        if (get_option(self::FLAG)!=='1' || !is_string($id) || !preg_match('/^[a-f0-9]{32}$/D',$id)) throw new RuntimeException('Recovery item not found.');
        $table=self::table('items');
        $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%s",$id),ARRAY_A);
        if (!$r || $wpdb->last_error) throw new RuntimeException('Recovery item not found.');
        return $r;
    }

    public static function event($id,$event) {
        global $wpdb;
        if (!in_array($event,array('prepared','quarantined','restored','restore_prepared','purged','interrupted','purge_prepared'),true)) throw new RuntimeException('Invalid recovery event.');
        if ($wpdb->insert(self::table('events'),array('item_id'=>$id,'event'=>$event,'recorded'=>time(),'actor'=>get_current_user_id()))!==1) throw new RuntimeException('Recovery event could not be recorded.');
    }

    public static function last_event($id) {
        global $wpdb; $table=self::table('events');
        $event=$wpdb->get_var($wpdb->prepare("SELECT event FROM $table WHERE item_id=%s ORDER BY seq DESC LIMIT 1",$id));
        if ($wpdb->last_error) throw new RuntimeException('Recovery ledger read failed.');
        return $event?:'prepared';
    }

    public static function stored($item) {
        if (!hash_equals($item['upload_root_hash'],hash('sha256',self::uploads()))) throw new RuntimeException('Uploads changed. Contact support before restoring.');
        $dir=self::storage(false);
        if (!hash_equals($item['storage_root_hash'],hash('sha256',$dir))) throw new RuntimeException('Private storage changed.');
        return $dir.'/'.$item['id'].'.bin';
    }

    public static function verify($path,$digest,$bytes,$max_links=1) {
        clearstatcache(true,$path);
        if (is_link($path) || !is_file($path) || realpath($path)!==$path) throw new RuntimeException('Recovery copy unavailable.');
        $s=@stat($path);
        if (!$s || $s['nlink']>$max_links || (int)$s['size']!==(int)$bytes) throw new RuntimeException('File changed.');
        $actual=@hash_file('sha256',$path);
        clearstatcache(true,$path); $again=@stat($path);
        if (!$actual || !hash_equals($digest,$actual) || !$again || !self::same($s,$again)) throw new RuntimeException('File integrity check failed.');
        return $again;
    }

    public static function same($a,$b) {
        return $a && $b && $a['dev']===$b['dev'] && $a['ino']===$b['ino'] && $a['size']===$b['size'] && $a['mtime']===$b['mtime'];
    }

    // A hard link is exclusive (fails on occupied destination); no overwrite.
    // If interrupted after linking, both locations still contain the same bytes.
    public static function restore($id) {
        return self::exclusive(static function() use($id) {
            $r=self::item($id); $source=self::stored($r); $dest=self::destination($r['relative_path']);
            $state=self::last_event($id);
            if (in_array($state,array('purged','restored'),true)) throw new RuntimeException('Item is already resolved.');
            $s=self::verify($source,$r['digest'],$r['bytes'],2);
            clearstatcache(true,$dest);
            if (file_exists($dest) || is_link($dest)) {
                // Resume interrupted move/restore only when the same inode
                // still exists. Even an identical but unrelated file is kept.
                if (!self::same($s,self::verify($dest,$r['digest'],$r['bytes'],2))) throw new RuntimeException('Original path is occupied. Download recovery copy instead.');
            } else {
                if ($s['nlink']!==1 || !@link($source,$dest)) throw new RuntimeException('Restore destination unavailable or host does not support safe linking.');
            }
            $d=self::verify($dest,$r['digest'],$r['bytes'],2);
            if (!self::same($s,$d)) throw new RuntimeException('Restore verification failed. Both paths retained.');
            // Record before removing only the extra private hard link.
            self::event($id,'restore_prepared');
            clearstatcache(true,$source);
            if (!self::same($d,@stat($source)) || is_link($source) || !@unlink($source)) throw new RuntimeException('Original restored; private copy retained for retry.');
            self::event($id,'restored');
            return true;
        });
    }

    public static function menu() {
        if (get_option(self::FLAG)==='1' && !is_multisite()) add_media_page('Media Purge file recovery','Media Purge file recovery','manage_options',self::PAGE,array(__CLASS__,'page'));
    }

    public static function url() { return admin_url('upload.php?page='.self::PAGE); }

    public static function page() {
        if (!current_user_can('manage_options') || is_multisite()) return;
        global $wpdb; $table=self::table('items'); $events=self::table('events');
        $page=max(1,min(1000000,absint($_GET['recovery_page']??1)));
        $total=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table");
        $last=max(1,(int)ceil($total/100)); $page=min($last,$page);
        $rows=$wpdb->get_results($wpdb->prepare("SELECT i.*, (SELECT e.event FROM $events e WHERE e.item_id=i.id ORDER BY e.seq DESC LIMIT 1) AS state FROM $table i ORDER BY i.created DESC,i.id DESC LIMIT 100 OFFSET %d",($page-1)*100),ARRAY_A);
        echo '<div class="wrap"><h1>Media Purge — file recovery</h1><p>Previously quarantined local files can be restored or downloaded without a Pro license. No automatic deletion. A quarantined file still uses disk space until permanently removed. Keep a separate backup.</p>';
        if (isset($_GET['recovery'])) echo '<div class="notice notice-info"><p>'.(isset($_GET['recovery']) && $_GET['recovery']==='ok'?'Recovery action completed.':'Recovery could not be completed safely. Check the original path, private storage or download the recovery copy.').'</p></div>';
        echo '<table class="widefat striped"><thead><tr><th>Original path</th><th>Size</th><th>Quarantined</th><th>Status</th><th>Recovery</th></tr></thead><tbody>';
        foreach($rows?:array() as $r) {
            $status=$r['state']?:'prepared';
            echo '<tr><td>'.esc_html($r['relative_path']).'</td><td>'.esc_html(size_format($r['bytes'])).'</td><td>'.esc_html(wp_date('Y-m-d H:i',(int)$r['created'])).'</td><td>'.esc_html($status).'</td><td>';
            if (!in_array($status,array('purged','restored'),true)) {
                $download=wp_nonce_url(add_query_arg(array('action'=>'wpmp_quarantine_download','item'=>$r['id']),admin_url('admin-post.php')),'wpmp_q_download_'.$r['id']);
                echo '<a class="button" href="'.esc_url($download).'">Download copy</a> ';
                echo '<form style="display:inline" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
                wp_nonce_field('wpmp_q_restore_'.$r['id']);
                echo '<input type="hidden" name="action" value="wpmp_quarantine_restore"><input type="hidden" name="item" value="'.esc_attr($r['id']).'"><button class="button" type="submit">Restore original</button></form>';
                do_action('wpmp_quarantine_recovery_actions',$r);
            }
            echo '</td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="5">No quarantine history.</td></tr>';
        echo '</tbody></table><p>Page '.esc_html($page).' of '.esc_html($last).'. ';
        if ($page>1) echo '<a class="button" href="'.esc_url(add_query_arg('recovery_page',$page-1,self::url())).'">Previous</a> ';
        if ($page<$last) echo '<a class="button" href="'.esc_url(add_query_arg('recovery_page',$page+1,self::url())).'">Next</a> ';
        echo '<a href="'.esc_url(admin_url('upload.php?page=media-purge')).'">Back to Media Purge</a></p></div>';
    }

    private static function request_id($mode,$source) {
        if (!current_user_can('manage_options') || is_multisite()) wp_die('Access denied.', '',array('response'=>403));
        $id=isset($source['item'])&&is_string($source['item'])?sanitize_text_field(wp_unslash($source['item'])):'';
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)) wp_die('Invalid recovery item.', '',array('response'=>400));
        check_admin_referer('wpmp_q_'.$mode.'_'.$id);
        return $id;
    }

    public static function restore_request() {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('Method not allowed.', '',array('response'=>405));
        $id=self::request_id('restore',$_POST);
        try {self::restore($id);$ok=true;}catch(Throwable $e){$ok=false;}
        wp_safe_redirect(add_query_arg('recovery',$ok?'ok':'failed',self::url())); exit;
    }

    public static function download_request() {
        $id=self::request_id('download',$_GET);
        try {
            self::exclusive(static function() use($id) {
                $r=self::item($id);$p=self::stored($r);
                $s=self::verify($p,$r['digest'],$r['bytes'],2);
                $fh=@fopen($p,'rb');
                if (!$fh || !self::same($s,fstat($fh))) {if($fh) fclose($fh);throw new RuntimeException('Recovery file changed.');}
                nocache_headers();header('Content-Type: application/octet-stream');
                header('X-Content-Type-Options: nosniff');
                header('Content-Disposition: attachment; filename="'.sanitize_file_name(basename($r['relative_path'])).'"');
                header('Content-Length: '.(int)$r['bytes']);
                fpassthru($fh);fclose($fh);
            });
        }catch(Throwable $e){if(!headers_sent())wp_die('Recovery copy unavailable.', '',array('response'=>409));}
        exit;
    }
}

<?php
// Invoke with wp --user=... eval-file sites.php extract|preview|merge SITE_ID PRIVATE_FILE.
use Dusk\Backup\Plugin;
use Dusk\Backup\Vault;

if (PHP_SAPI!=='cli'||!defined('WP_CLI')||!WP_CLI||!Plugin::allowed()||count($args)!==3) {
    throw new RuntimeException('An authorized operator on the primary site is required.');
}
[$action,$target,$path]=$args;
Vault::check(in_array($action,['extract','preview','merge'],true) && ctype_digit($target) && (int)$target>0,'site');
$directory=realpath(dirname($path));
Vault::check($directory && $directory.DIRECTORY_SEPARATOR.basename($path)===$path && !is_link($path)
    && !str_starts_with($directory.'/',realpath(ABSPATH).'/') && (DIRECTORY_SEPARATOR!=='/'||!(fileperms($directory)&0077)),'path');
$target=(int)$target;
if (is_multisite()) {
    $site=get_site($target);
    Vault::check($site && !$site->deleted && !$site->archived && !$site->spam && (int)$site->network_id===get_current_network_id(),'site');
} else {
    Vault::check($target===get_current_blog_id(),'site');
}
$vault=Plugin::vault();
$operator=get_current_user_id();
$extended='1'===getenv('DUSK_TRANSFER_EXTENDED');
$format=$extended?'dusk-content-2':'dusk-content-1';
$assets=$path.'.media';
$keys=array_filter(explode(',',(string)getenv('DUSK_POST_FIELDS')));
foreach ($keys as $key) {
    Vault::check(preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,127}$/D',$key) && !is_protected_meta($key,'post'),'field');
}
$types=['image/png'=>'png','image/jpeg'=>'jpg','image/gif'=>'gif','image/webp'=>'webp'];
$created=[];
$transaction=false;
$committing=false;
if ('extract'!==$action) {
    $raw=file_get_contents($path);
    $pin=(string)getenv('DUSK_BACKUP_IMPORT_SHA256');
    Vault::check(hash_equals($pin,hash('sha256',$raw)),'digest');
    $bundle=json_decode($raw,true,128,JSON_THROW_ON_ERROR);
    Vault::check($bundle['format']===$format && !empty($bundle['entries']) && is_array($bundle['entries']),'format');
}
$switched=is_multisite() && $target!==get_current_blog_id();
if ($switched) {
    switch_to_blog($target);
}
try {
    $url=home_url();
    Vault::check(current_user_can('edit_others_posts') && current_user_can('edit_others_pages'),'operator');
    if ('extract'===$action) {
        $items=[];
        $images=[];
        if ($extended) {
            umask(0077);
            Vault::check(!file_exists($path) && !file_exists($assets) && !is_link($assets) && mkdir($assets,0700),'path');
            $uploads=wp_get_upload_dir();
            $base=realpath($uploads['basedir']);
            $attachments=get_posts(['post_type'=>'attachment','post_status'=>'inherit','posts_per_page'=>-1,'orderby'=>'ID','order'=>'ASC']);
            foreach ($attachments as $attachment) {
                $id=$attachment->ID;
                $file=get_attached_file($id,true);
                $mime=$attachment->post_mime_type;
                if (!isset($types[$mime])) continue;
                Vault::check($base && $file && !is_link($file) && is_file($file) &&
                    str_starts_with(realpath($file),$base.DIRECTORY_SEPARATOR) && wp_get_image_mime($file)===$mime,'media');
                $hash=hash_file('sha256',$file);
                $dest=$assets.'/'.$id;
                Vault::check(copy($file,$dest) && hash_file('sha256',$dest)===$hash,'copy');
                $images[]=['id'=>$id,'parent'=>(int)$attachment->post_parent,'hash'=>$hash,'mime'=>$mime,
                    'url'=>wp_get_attachment_url($id),'relative'=>get_post_meta($id,'_wp_attached_file',true),'title'=>$attachment->post_title,'alt'=>get_post_meta($id,'_wp_attachment_image_alt',true)];
            }
        }
        $query=['post_type'=>['post','page'],'post_status'=>['publish','draft','private','pending','future'],'posts_per_page'=>100,
            'orderby'=>'ID','order'=>'ASC','suppress_filters'=>true,'ignore_sticky_posts'=>true];
        for ($page=1;;++$page) {
            $posts=get_posts($query+['paged'=>$page]);
            foreach ($posts as $post) {
                Vault::check(''===$post->post_password,'protected');
                $terms=[];
                if ('post'===$post->post_type) {
                    foreach (['category','post_tag'] as $taxonomy) {
                        $terms[$taxonomy]=wp_get_object_terms($post->ID,$taxonomy,['fields'=>'names']);
                        Vault::check(!is_wp_error($terms[$taxonomy]),'taxonomy');
                    }
                }
                $extra=[];
                if ($extended) {
                    $comments=[];
                    foreach (get_comments(['post_id'=>$post->ID,'status'=>'approve','type'=>'comment','orderby'=>'comment_ID','order'=>'ASC','hierarchical'=>false]) as $c) {
                        $comments[]=['id'=>(int)$c->comment_ID,'parent'=>(int)$c->comment_parent,'author'=>$c->comment_author,'content'=>$c->comment_content];
                    }
                    $fields=[];
                    foreach ($keys as $key) {
                        $values=get_post_custom_values($key,$post->ID);
                        foreach ($values??[] as $value) {
                            Vault::check(is_string($value) && !is_serialized($value),'field');
                            $fields[$key][]=$value;
                        }
                    }
                    $extra=['author'=>(int)$post->post_author,'image'=>(int)get_post_thumbnail_id($post->ID),'comments'=>$comments,'fields'=>$fields];
                }
                $items[]=$extra+['id'=>$post->ID,'parent'=>$post->post_parent,'type'=>$post->post_type,'slug'=>$post->post_name ?: 'entry-'.$post->ID,
                    'title'=>$post->post_title,'content'=>$post->post_content,'excerpt'=>$post->post_excerpt,'terms'=>$terms];
            }
            if (count($posts)<100) break;
        }
        $bytes=wp_json_encode(['format'=>$format,'origin'=>$url,'entries'=>$items]+($extended?['images'=>$images,'site'=>$target]:[]),JSON_THROW_ON_ERROR);
        umask(0077);
        $fp=fopen($path,'xb');
        Vault::check($fp && fwrite($fp,$bytes)===strlen($bytes) && fclose($fp),'write');
        echo hash('sha256',$bytes).PHP_EOL;
        return;
    }
    Vault::check($url!==$bundle['origin'] && preg_match('~^https?://[A-Za-z0-9.:_/-]+$~D',$bundle['origin']),'origin');
    $authors=[];
    $images=[];
    if ($extended) {
        Vault::check(!is_link($assets) && realpath($assets)===$assets && (DIRECTORY_SEPARATOR!=='/'||!(fileperms($assets)&0077)),'path');
        $authors=json_decode((string)getenv('DUSK_AUTHOR_MAP'),true,64,JSON_THROW_ON_ERROR);
        Vault::check(is_array($authors) && is_array($bundle['images']) && current_user_can('upload_files') && current_user_can('moderate_comments'),'operator');
        foreach ($bundle['images'] as $image) {
            $id=$image['id'];
            Vault::check(is_int($id) && $id>0 && !isset($images[$id]) && isset($types[$image['mime']]) &&
                is_string($image['url']) && preg_match('~^https?://[^/]+/.+~D',$image['url']) &&
                !empty($image['relative']) && !str_contains($image['relative'],'..') &&
                str_ends_with($image['url'],'/'.$image['relative']),'attachment URL');
            $file=$assets.'/'.$id;
            Vault::check(!is_link($file) && is_file($file) && hash_equals($image['hash'],hash_file('sha256',$file)) &&
                wp_get_image_mime($file)===$image['mime'],'image digest or type');
            $images[$id]=$image;
        }
    }
    $pending=[];
    $slugs=[];
    global $wpdb;
    foreach ($bundle['entries'] as $entry) {
        $slug=$entry['slug'];
        $id=$entry['id'];
        Vault::check(is_int($id) && $id>0 && !isset($pending[$id]) && in_array($entry['type'],['post','page'],true)
            && $slug!=='' && sanitize_title($slug)===$slug && !isset($slugs[$slug]),'conflict');
        $found=$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_name=%s LIMIT 1",$slug));
        Vault::check(!$found && !$wpdb->last_error,'conflict');
        if ($extended) {
            $author=$authors[$entry['author']]??null;
            Vault::check(is_int($author) && get_userdata($author) && (is_user_member_of_blog($author) || is_super_admin($author)),'author');
            Vault::check(!$entry['image'] || isset($images[$entry['image']]),'featured image');
            $seen=[];
            foreach ($entry['comments'] as $comment) {
                Vault::check($comment['id']>0 && !isset($seen[$comment['id']]) && (!$comment['parent'] || isset($seen[$comment['parent']])),'comment');
                $seen[$comment['id']]=true;
            }
            foreach ($entry['fields'] as $key=>$values) {
                Vault::check(in_array($key,$keys,true) && is_array($values),'field');
                foreach ($values as $v) Vault::check(is_string($v) && !is_serialized($v),'field');
            }
        }
        $pending[$id]=$entry;
        $slugs[$slug]=true;
    }
    $ordered=[];
    while ($pending) {
        $prior=count($pending);
        foreach ($pending as $id=>$item) {
            if (!$item['parent'] || isset($ordered[$item['parent']])) {
                $ordered[$id]=$item;
                unset($pending[$id]);
            }
        }
        Vault::check(count($pending)<$prior,'parent');
    }
    echo wp_json_encode(['target'=>$url,'entries'=>count($ordered),'images'=>count($images),'authors'=>$authors,'status'=>'draft']).PHP_EOL;
    if ('preview'===$action) return;
    Vault::check(getenv('DUSK_CONFIRM_SITE')===$url && defined('DISABLE_WP_CRON') && DISABLE_WP_CRON,'confirm');
    if ($switched) restore_current_blog();
    $switched=false;
    $safety=$vault->run('create',['mode'=>'database']);
    echo 'Recovery point '.$safety['id'].PHP_EOL;
    if ($target!==get_current_blog_id()) {
        switch_to_blog($target);
        $switched=true;
    }
    $map=[];
    $media=[];
    $urls=[];
    if (!defined('SQLITE_DB_DROPIN_VERSION')) {
        foreach ([$wpdb->posts,$wpdb->postmeta,$wpdb->terms,$wpdb->term_taxonomy,$wpdb->term_relationships,$wpdb->comments,$wpdb->commentmeta,$wpdb->options] as $table) {
            Vault::check('InnoDB'===$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table)),'engine');
        }
        $token=bin2hex(random_bytes(24));
        Vault::check(false!==$wpdb->query($wpdb->prepare('SET @dusk_merge=%s',$token)) && false!==$wpdb->query('START TRANSACTION'),'transaction');
        $transaction=true;
    }
    if ($images) {
        require_once ABSPATH.'wp-admin/includes/image.php';
        $uploads=wp_upload_dir();
        Vault::check(!$uploads['error'] && !is_link($uploads['path']) && str_starts_with(realpath($uploads['path']).DIRECTORY_SEPARATOR,realpath($uploads['basedir']).DIRECTORY_SEPARATOR),'uploads');
        foreach ($images as $id=>$image) {
            $name='dusk-'.bin2hex(random_bytes(16)).'.'.$types[$image['mime']];
            $file=$uploads['path'].'/'.$name;
            $out=fopen($file,'xb');
            Vault::check((bool)$out,'write');
            $created[]=$file;
            $in=fopen($assets.'/'.$id,'rb');
            Vault::check(false!==stream_copy_to_stream($in,$out) && fclose($out) && fclose($in) && hash_equals($image['hash'],hash_file('sha256',$file)),'copy');
            $new=wp_insert_attachment(['post_title'=>sanitize_text_field($image['title']),'post_mime_type'=>$image['mime'],'post_status'=>'inherit','guid'=>$uploads['url'].'/'.$name],$file,0,true);
            Vault::check(!is_wp_error($new) && $new,'media');
            $media[$id]=$new;
            $resolved=wp_get_attachment_url($new);
            // WP_CONTENT_URL can still refer to the network primary site after switch_to_blog.
            if (is_multisite() && str_starts_with($resolved,WP_CONTENT_URL.'/uploads/sites/')) {
                $resolved=rtrim(get_option('siteurl'),'/').'/wp-content'.substr($resolved,strlen(WP_CONTENT_URL));
            }
            $urls[$image['url']]=$resolved;
            $urls[$bundle['origin'].'/wp-content/uploads/sites/'.($bundle['site']??1).'/'.$image['relative']]=$resolved;
            $size=wp_getimagesize($file);
            Vault::check($size && wp_update_attachment_metadata($new,['width'=>$size[0],'height'=>$size[1],'file'=>_wp_relative_upload_path($file),'sizes'=>[]]),'metadata');
            if ($image['alt']!=='') Vault::check((bool)add_post_meta($new,'_wp_attachment_image_alt',sanitize_text_field($image['alt']),true),'alt');
        }
    }
    foreach ($ordered as $id=>$entry) {
        $found=$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_name=%s LIMIT 1",$entry['slug']));
        Vault::check(!$found && !$wpdb->last_error,'conflict');
        $replace=static fn($s)=>str_replace([$bundle['origin'],str_replace('/','\/',$bundle['origin'])],[$url,str_replace('/','\/',$url)],strtr($s,$urls));
        $new=wp_insert_post(wp_slash(['post_type'=>$entry['type'],'post_status'=>'draft','post_author'=>$extended?$authors[$entry['author']]:$operator,
            'post_parent'=>$map[$entry['parent']]??0,'post_title'=>$entry['title'],'post_name'=>$entry['slug'],
            'post_content'=>$replace($entry['content']),'post_excerpt'=>$replace($entry['excerpt'])]),true);
        Vault::check(!is_wp_error($new) && $new && get_post_field('post_name',$new)===$entry['slug'],'write');
        $map[$id]=$new;
        if ($extended) {
            if ($entry['image']) Vault::check((bool)add_post_meta($new,'_thumbnail_id',$media[$entry['image']],true),'thumbnail');
            foreach ($entry['fields'] as $key=>$values) {
                foreach ($values as $v) Vault::check((bool)add_post_meta($new,$key,wp_slash($replace($v))),'field');
            }
            $comments=[];
            foreach ($entry['comments'] as $comment) {
                $cid=wp_insert_comment(wp_slash(['comment_post_ID'=>$new,'comment_author'=>sanitize_text_field($comment['author']),
                    'comment_content'=>wp_kses_post($replace($comment['content'])),'comment_parent'=>$comments[$comment['parent']]??0,'comment_approved'=>0,'user_id'=>0]));
                Vault::check((bool)$cid,'comment');
                $comments[$comment['id']]=$cid;
            }
        }
        foreach ($entry['terms'] as $taxonomy=>$terms) {
            Vault::check(in_array($taxonomy,['category','post_tag'],true) && is_array($terms),'taxonomy');
            $ids=[];
            foreach ($terms as $term) {
                $existing=term_exists($term,$taxonomy) ?: wp_insert_term($term,$taxonomy);
                Vault::check(!is_wp_error($existing),'taxonomy');
                $ids[]=(int)$existing['term_id'];
            }
            Vault::check(!is_wp_error(wp_set_object_terms($new,$ids,$taxonomy)),'taxonomy');
        }
    }
    foreach ($images as $id=>$image) {
        if (isset($map[$image['parent']])) {
            Vault::check(1===$wpdb->update($wpdb->posts,['post_parent'=>$map[$image['parent']]],['ID'=>$media[$id]]),'attachment');
        }
    }
    if ($transaction) {
        Vault::check($token===$wpdb->get_var('SELECT @dusk_merge'),'session');
        $committing=true;
        Vault::check(false!==$wpdb->query('COMMIT') && $token===$wpdb->get_var('SELECT @dusk_merge'),'commit');
        $transaction=false;
    }
    wp_cache_flush();
    echo wp_json_encode($map).PHP_EOL;
} catch (Throwable $e) {
    if ($transaction && false!==$wpdb->query('ROLLBACK') && !$committing && $token===$wpdb->get_var('SELECT @dusk_merge')) {
        foreach ($created as $file) wp_delete_file($file);
    }
    wp_cache_flush();
    throw $e;
} finally {
    if ($switched) restore_current_blog();
}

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
if ('extract'!==$action) {
    $raw=file_get_contents($path);
    $pin=(string)getenv('DUSK_BACKUP_IMPORT_SHA256');
    Vault::check(hash_equals($pin,hash('sha256',$raw)),'digest');
    $bundle=json_decode($raw,true,128,JSON_THROW_ON_ERROR);
    Vault::check($bundle['format']==='dusk-content-1' && !empty($bundle['entries']) && is_array($bundle['entries']),'format');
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
                $items[]=['id'=>$post->ID,'parent'=>$post->post_parent,'type'=>$post->post_type,'slug'=>$post->post_name ?: 'entry-'.$post->ID,
                    'title'=>$post->post_title,'content'=>$post->post_content,'excerpt'=>$post->post_excerpt,'terms'=>$terms];
            }
            if (count($posts)<100) break;
        }
        $bytes=wp_json_encode(['format'=>'dusk-content-1','origin'=>$url,'entries'=>$items],JSON_THROW_ON_ERROR);
        umask(0077);
        $fp=fopen($path,'xb');
        Vault::check($fp && fwrite($fp,$bytes)===strlen($bytes) && fclose($fp),'write');
        echo hash('sha256',$bytes).PHP_EOL;
        return;
    }
    Vault::check($url!==$bundle['origin'] && preg_match('~^https?://[A-Za-z0-9.:_/-]+$~D',$bundle['origin']),'origin');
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
    echo wp_json_encode(['target'=>$url,'entries'=>count($ordered),'status'=>'draft']).PHP_EOL;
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
    foreach ($ordered as $id=>$entry) {
        $replace=static fn($s)=>str_replace([$bundle['origin'],str_replace('/','\/',$bundle['origin'])],[$url,str_replace('/','\/',$url)],$s);
        $new=wp_insert_post(wp_slash(['post_type'=>$entry['type'],'post_status'=>'draft','post_author'=>$operator,
            'post_parent'=>$map[$entry['parent']]??0,'post_title'=>$entry['title'],'post_name'=>$entry['slug'],
            'post_content'=>$replace($entry['content']),'post_excerpt'=>$replace($entry['excerpt'])]),true);
        Vault::check(!is_wp_error($new) && $new && get_post_field('post_name',$new)===$entry['slug'],'write');
        $map[$id]=$new;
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
    echo wp_json_encode($map).PHP_EOL;
} finally {
    if ($switched) restore_current_blog();
}

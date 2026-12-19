<?php
if (!defined('ABSPATH')) exit;
/** One-time, per-site migration from the pre-directory 2.0.x releases. */
final class SYSTAIRE_Migration {
 const LOCK='systaire_upgrade_lock';
 const SCHEMA_OPTION='systaire_storage_version';
 const SCHEMA_VERSION='1';
 private static $stage='';
 static function stage(){return self::$stage;}
 static function fail($stage){self::$stage=$stage;return false;}
 /** Use an uncached, owner-specific database lease; never delete another worker's lock. */
 static function acquire(){
  global $wpdb;
  self::$stage='';$owner=time().':'.wp_generate_uuid4();
  for($attempt=0;$attempt<2;$attempt++){
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock insertion, independent of persistent option caches.
   $insert=$wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (option_name,option_value,autoload) VALUES (%s,%s,%s)',$wpdb->options,self::LOCK,$owner,'no'));
   if($insert===false||$wpdb->last_error)return self::fail('lock_db');
   if($insert===1){self::clear_lock_cache();return $owner;}
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the actual lease rather than an object-cache copy.
   $current=$wpdb->get_var($wpdb->prepare('SELECT option_value FROM %i WHERE option_name=%s',$wpdb->options,self::LOCK));
   if($wpdb->last_error)return self::fail('lock_db');
   if($current===null)continue;
   // Numeric leases from 2.0.5/2.0.6 are supported for interrupted upgrades.
   if(!preg_match('/^[0-9]+(?::[a-f0-9-]+)?$/D',(string)$current))return self::fail('lock_invalid');
   if((int)$current>=time()-HOUR_IN_SECONDS)return self::fail('lock_busy');
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-delete only the observed expired lease.
   $removed=$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_name=%s AND option_value=%s',$wpdb->options,self::LOCK,$current));
   if($removed===false||$wpdb->last_error)return self::fail('lock_db');
   self::clear_lock_cache();
  }
  return self::fail('lock_busy');
 }
 static function owns($owner){
  global $wpdb;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm lease ownership before committing completion.
  $current=$wpdb->get_var($wpdb->prepare('SELECT option_value FROM %i WHERE option_name=%s',$wpdb->options,self::LOCK));
  return !$wpdb->last_error&&$current===$owner;
 }
 static function release($owner){
  global $wpdb;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the owner may release its lease.
  $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_name=%s AND option_value=%s',$wpdb->options,self::LOCK,$owner));
  self::clear_lock_cache();
 }
 private static function clear_lock_cache(){wp_cache_delete(self::LOCK,'options');wp_cache_delete('notoptions','options');}
 static function table_exists($table){
  global $wpdb;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect the actual table during a schema upgrade.
  return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table;
 }
 /** Verify the columns and primary key expected by the aggregate queries. */
 static function valid_table($table){
  global $wpdb;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema verification only during storage initialization.
  $columns=$wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i',$table));
  if($wpdb->last_error||array_diff(['day','kind','source','hits'],(array)$columns))return false;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm the unique aggregate key before enabling analytics.
  $index=$wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name=%s',$table,'PRIMARY'),ARRAY_A);
  if($wpdb->last_error||!is_array($index))return false;
  $key=[];foreach($index as $part)$key[(int)$part['Seq_in_index']]=$part['Column_name'];ksort($key);
  return array_values($key)===['day','kind','source'];
 }
 static function has_legacy_version(){
  global $wpdb;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm the old migration marker against the database, not a stale cached option.
  $version=$wpdb->get_var($wpdb->prepare('SELECT option_value FROM %i WHERE option_name=%s',$wpdb->options,'sar_version'));
  return in_array($version,['2.0.0','2.0.1','2.0.2','2.0.3','2.0.4'],true);
 }
 static function run(){
  global $wpdb;
  self::$stage='';
  // Refresh legacy option caches once under the upgrade lock, including old autoloaded options.
  foreach(['alloptions','notoptions','sar_version','sar_audit_history','systaire_audit_history'] as $key)wp_cache_delete($key,'options');
  // Never touch the old short-prefix namespace on a fresh installation.
  $legacy=self::has_legacy_version();if($wpdb->last_error)return self::fail('legacy_marker');
  if(!$legacy)return true;
  // Legacy identifiers are used only for migration and explicit uninstall.
  $legacy_table=$wpdb->prefix.'sar_daily';$table=SYSTAIRE_Analytics::table();
  $legacy_exists=self::table_exists($legacy_table);if($wpdb->last_error)return self::fail('legacy_table_check');
  if($legacy_exists){
   $new_exists=self::table_exists($table);if($wpdb->last_error)return self::fail('legacy_table_check');
   if(!$new_exists){
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Rename only the plugin's old aggregate table.
    if(false===$wpdb->query($wpdb->prepare('RENAME TABLE %i TO %i',$legacy_table,$table)))return self::fail('legacy_table_rename');
   }else{
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Idempotent recovery if both plugin tables exist.
    if(false===$wpdb->query($wpdb->prepare('INSERT INTO %i (day,kind,source,hits) SELECT day,kind,source,hits FROM %i ON DUPLICATE KEY UPDATE hits=GREATEST(%i.hits,VALUES(hits))',$table,$legacy_table,$table)))return self::fail('legacy_table_merge');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Remove the legacy table after successful transfer.
    if(false===$wpdb->query($wpdb->prepare('DROP TABLE %i',$legacy_table)))return self::fail('legacy_table_cleanup');
   }
  }
  foreach(['sar_audit_history'=>'systaire_audit_history'] as $old=>$new){
   $value=get_option($old,false);if($wpdb->last_error)return self::fail('history');
   if($value!==false){
    $current=get_option($new,false);if($wpdb->last_error)return self::fail('history');
    if(!is_array($value)||($current!==false&&!is_array($current)))return self::fail('history');
    if($current===false)$merged=$value;
    else{
     // Recovery can encounter both histories. Keep the latest 30 unique snapshots.
     $merged=[];$seen=[];foreach(array_merge($current,$value) as $snapshot){$id=hash('sha256',(string)wp_json_encode($snapshot));if(!isset($seen[$id])){$seen[$id]=true;$merged[]=$snapshot;}}
     usort($merged,function($a,$b){return strtotime($b['date']??'')<=>strtotime($a['date']??'');});$merged=array_slice($merged,0,30);
    }
    update_option($new,$merged,false);if(get_option($new,false)!==$merged)return self::fail('history');
    delete_option($old);if(get_option($old,false)!==false)return self::fail('history');
   }
  }
  foreach(['_sar_exclude'=>'_systaire_exclude','_sar_priority'=>'_systaire_priority','_sar_faq'=>'_systaire_faq'] as $old=>$new){
   $last=0;
   do{
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded migration of the plugin's exact metadata keys.
    $ids=$wpdb->get_col($wpdb->prepare('SELECT meta_id FROM %i WHERE meta_key=%s AND meta_id>%d ORDER BY meta_id LIMIT 200',$wpdb->postmeta,$old,$last));
    if($wpdb->last_error)return self::fail('metadata');
    foreach($ids as $mid){$last=(int)$mid;$meta=get_metadata_by_mid('post',$last);if($wpdb->last_error)return self::fail('metadata');if(!$meta||$meta->meta_key!==$old)continue;
     if(metadata_exists('post',(int)$meta->post_id,$new)){
      // Preserve an explicit legacy exclusion even if a partial migration left a conflicting new value.
      if($old==='_sar_exclude'&&!empty($meta->meta_value)&&!get_post_meta((int)$meta->post_id,$new,true)){update_post_meta((int)$meta->post_id,$new,1);if(!get_post_meta((int)$meta->post_id,$new,true))return self::fail('metadata');}
      if(!delete_metadata_by_mid('post',$last))return self::fail('metadata');
     }
     elseif(!update_metadata_by_mid('post',$last,$meta->meta_value,$new))return self::fail('metadata');
    }
   }while(count($ids)===200);
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Never mark migration complete if legacy metadata remains.
   $remaining=$wpdb->get_var($wpdb->prepare('SELECT meta_id FROM %i WHERE meta_key=%s LIMIT 1',$wpdb->postmeta,$old));
   if($wpdb->last_error||$remaining!==null)return self::fail('metadata');
  }
  delete_transient('sar_candidate_ids');wp_clear_scheduled_hook('sar_daily_cleanup');delete_option('sar_version');
  if(self::has_legacy_version()||$wpdb->last_error)return self::fail('legacy_marker');
  return true;
 }
}

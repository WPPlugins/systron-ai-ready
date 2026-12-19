<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
function systron_ai_ready_uninstall_site(){
 global $wpdb;
 $legacy=in_array(get_option('sar_version',false),['2.0.0','2.0.1','2.0.2','2.0.3','2.0.4'],true);
 $options=['systron_ai_ready','systaire_version','systaire_storage_version','systaire_upgrade_lock','systaire_audit_history','rewrite_rules'];
 $keys=['_systaire_exclude','_systaire_priority','_systaire_faq'];$tables=['systaire_daily'];
 if($legacy){$options=array_merge($options,['sar_version','sar_audit_history']);$keys=array_merge($keys,['_sar_exclude','_sar_priority','_sar_faq']);$tables[]='sar_daily';delete_transient('sar_candidate_ids');wp_clear_scheduled_hook('sar_daily_cleanup');}
 foreach($options as $option)delete_option($option);
 delete_transient('systaire_candidate_ids');wp_clear_scheduled_hook('systaire_daily_cleanup');
 foreach($keys as $key)delete_post_meta_by_key($key);
 foreach($tables as $suffix){$table=$wpdb->prefix.$suffix;
  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Drop only this plugin's custom table during explicit uninstall.
  $wpdb->query($wpdb->prepare("DROP TABLE IF EXISTS %i",$table));
 }
}
function systron_ai_ready_uninstall(){if(is_multisite()){foreach(get_sites(['fields'=>'ids','number'=>0]) as $id){switch_to_blog($id);systron_ai_ready_uninstall_site();restore_current_blog();}}else systron_ai_ready_uninstall_site();}
systron_ai_ready_uninstall();

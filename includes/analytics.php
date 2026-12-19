<?php
if (!defined('ABSPATH')) exit;
final class SYSTAIRE_Analytics {
 static function table(){global $wpdb;return $wpdb->prefix.'systaire_daily';}
 static function init(){add_action('template_redirect',[__CLASS__,'record'],20);add_action('systaire_daily_cleanup',[__CLASS__,'cleanup']);add_action('update_option_'.SYSTAIRE_Core::OPT,[__CLASS__,'schedule']);}
 static function install(){global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$table=self::table();$collate=$wpdb->get_charset_collate();dbDelta("CREATE TABLE $table (\n day date NOT NULL,\n kind varchar(12) NOT NULL,\n source varchar(40) NOT NULL,\n hits bigint unsigned NOT NULL DEFAULT 0,\n PRIMARY KEY  (day,kind,source)\n) $collate;");self::schedule();}
 static function schedule(){if(SYSTAIRE_Core::opts()['analytics']){if(!wp_next_scheduled('systaire_daily_cleanup'))wp_schedule_event(time()+HOUR_IN_SECONDS,'daily','systaire_daily_cleanup');}elseif(!wp_next_scheduled('systaire_daily_cleanup')){ // Retain expiration even if collection is disabled.
 wp_schedule_event(time()+HOUR_IN_SECONDS,'daily','systaire_daily_cleanup');}}
 static function classify($ua,$ref){foreach(array_merge(SYSTAIRE_Core::bots()['search'],SYSTAIRE_Core::bots()['training'],['ChatGPT-User','Claude-User','Perplexity-User','Googlebot','bingbot']) as $bot)if(preg_match('/(?<![a-z0-9_-])'.preg_quote($bot,'/').'(?![a-z0-9_-])/i',$ua))return ['crawler',$bot];$host=strtolower((string)wp_parse_url($ref,PHP_URL_HOST));foreach(['ChatGPT'=>['chatgpt.com','chat.openai.com'],'Claude'=>['claude.ai'],'Perplexity'=>['perplexity.ai'],'Gemini'=>['gemini.google.com'],'Copilot'=>['copilot.microsoft.com']] as $source=>$domains)foreach($domains as $domain)if($host===$domain||substr($host,-strlen('.'.$domain))==='.' . $domain)return ['referral',$source];return [] ;}
 static function record(){if(!SYSTAIRE_Core::opts()['analytics']||!get_option('blog_public')||is_user_logged_in()||is_admin()||is_preview()||is_feed()||is_404()||is_search()||(!is_front_page()&&!is_singular())||sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']??''))!=='GET')return;if(is_singular()&&post_password_required())return;$ua=sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']??''));$ref=sanitize_text_field(wp_unslash($_SERVER['HTTP_REFERER']??''));$event=self::classify($ua,$ref);if(!$event)return;global $wpdb;$table=self::table();
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom aggregate table write; must be atomic and uncached.
 $wpdb->query($wpdb->prepare("INSERT INTO %i (day,kind,source,hits) VALUES (%s,%s,%s,1) ON DUPLICATE KEY UPDATE hits=hits+1",$table,gmdate('Y-m-d'),$event[0],$event[1]));}
 static function cleanup(){if(SYSTAIRE_Core::migration_failed())return;global $wpdb;$table=self::table();
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom aggregate table write; must be atomic and uncached.
 $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE day < %s",$table,gmdate('Y-m-d',time()-DAY_IN_SECONDS*SYSTAIRE_Core::opts()['retention'])));}
 static function rows(){global $wpdb;$table=self::table();
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- On-demand report from private aggregate table; read fresh counters.
 return (array)$wpdb->get_results($wpdb->prepare("SELECT day,kind,source,hits FROM %i ORDER BY day DESC,kind,source LIMIT 20000",$table),ARRAY_A);}
 static function reset(){global $wpdb;$table=self::table();
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom aggregate table write; must be atomic and uncached.
 $wpdb->query($wpdb->prepare("DELETE FROM %i",$table));}
}

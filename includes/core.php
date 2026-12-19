<?php
if (!defined('ABSPATH')) exit;
final class SYSTAIRE_Core {
 const OPT='systron_ai_ready';
 const VERSION='2.0.7';
 static function defaults(){return ['llms'=>1,'full'=>0,'markdown'=>0,'schema'=>0,'faq_schema'=>0,'article_schema'=>0,'name'=>'','description'=>'','profiles'=>'','limit'=>50,'training'=>'inherit','search'=>'inherit','types'=>['post','page'],'analytics'=>0,'retention'=>90];}
 private static $migration_failed=false;
 private static $migration_stage='';
 static function opts(){
  $opts=wp_parse_args((array)get_option(self::OPT,[]),self::defaults());
  // Fail closed if an existing site's exclusions cannot yet be migrated.
  if(self::$migration_failed){foreach(['llms','full','markdown','schema','faq_schema','article_schema','analytics'] as $key)$opts[$key]=0;$opts['search']=$opts['training']='inherit';}
  return $opts;
 }
 static function migration_notice(){
  if(!self::$migration_failed||!current_user_can('manage_options'))return;
  $stages=[
   'lock_busy'=>__('Another storage upgrade is running, or a previous request was interrupted. Retry after it finishes. Abandoned locks become eligible for recovery after one hour.','systron-ai-ready'),
   'lock_lost'=>__('Upgrade lock ownership changed before completion. Reload to retry.','systron-ai-ready'),
   'lock_db'=>__('Could not acquire the database upgrade lock.','systron-ai-ready'),
   'lock_invalid'=>__('The stored upgrade lock has an unexpected format. Ask your database administrator to inspect it.','systron-ai-ready'),
   'legacy_table_check'=>__('Could not inspect the legacy analytics table.','systron-ai-ready'),
   'legacy_table_rename'=>__('Could not rename the legacy analytics table.','systron-ai-ready'),
   'legacy_table_merge'=>__('Could not merge the legacy analytics records.','systron-ai-ready'),
   'legacy_table_cleanup'=>__('Could not remove the already migrated legacy analytics table.','systron-ai-ready'),
   'history'=>__('Could not migrate the stored audit history.','systron-ai-ready'),
   'metadata'=>__('Could not migrate post exclusions, priorities or FAQs.','systron-ai-ready'),
   'legacy_marker'=>__('Could not finalize the legacy migration marker.','systron-ai-ready'),
   'table_check'=>__('Could not inspect the analytics table.','systron-ai-ready'),
   'table_install'=>__('Could not create or verify the analytics table.','systron-ai-ready'),
   'table_schema'=>__('The analytics table exists but its expected columns or primary key could not be verified. Ask your database administrator to inspect it.','systron-ai-ready'),
   'schema_marker'=>__('Could not save the storage schema version.','systron-ai-ready'),
   'exception'=>__('An unexpected error interrupted storage initialization.','systron-ai-ready'),
  ];
  echo '<div class="notice notice-error"><p>'.esc_html__('Systron AI Ready storage upgrade is not complete. Discovery and analytics are paused. Reload to retry; do not delete the plugin or its data.','systron-ai-ready').'</p><p>'.esc_html($stages[self::$migration_stage]??$stages['exception']).'</p></div>';
 }
 static function migration_failed(){return self::$migration_failed;}
 static function types(){ $out=[]; foreach(get_post_types(['public'=>true],'objects') as $type=>$obj) if($type!=='attachment' && is_post_type_viewable($obj)) $out[$type]=$obj->labels->singular_name; return $out; }
 static function selected_types(){return array_values(array_intersect(array_keys(self::types()),(array)self::opts()['types']));}
 static function init(){
  add_action('init',[__CLASS__,'rewrite']); add_filter('query_vars',[__CLASS__,'vars']);
  add_action('template_redirect',[__CLASS__,'serve'],0); add_filter('robots_txt',[__CLASS__,'robots'],90,2);
  add_action('init',[__CLASS__,'upgrade'],1); add_action('admin_notices',[__CLASS__,'migration_notice']);
  add_action('save_post',[__CLASS__,'invalidate']); add_action('deleted_post',[__CLASS__,'invalidate']); add_action('transition_post_status',[__CLASS__,'invalidate']);
  add_action('update_option_'.self::OPT,[__CLASS__,'invalidate']);
  foreach([self::OPT,'wpseo','rank_math_modules','active_plugins','active_sitewide_plugins'] as $option){add_action('update_option_'.$option,[__CLASS__,'invalidate_rewrites']);}
  add_action('activated_plugin',[__CLASS__,'invalidate_rewrites']);add_action('deactivated_plugin',[__CLASS__,'invalidate_rewrites']);
  add_action('wp_head',[__CLASS__,'schema'],30);
 }
 static function invalidate(){delete_transient('systaire_candidate_ids');}
 static function invalidate_rewrites(){delete_option('rewrite_rules');}
 static function rewrite(){if(self::$migration_failed)return;if(self::generates_llms())add_rewrite_rule('^llms\.txt$','index.php?systaire_file=llms','top');add_rewrite_rule('^llms-full\.txt$','index.php?systaire_file=full','top');add_rewrite_rule('^ai-content/([0-9]+)\.md$','index.php?systaire_file=markdown&systaire_id=$matches[1]','top');}
 static function vars($v){return array_merge($v,['systaire_file','systaire_id','systron_llms']);}
 static function activate($network=false){self::upgrade();if(!self::$migration_failed){self::rewrite();flush_rewrite_rules(false);SYSTAIRE_Analytics::schedule();}}
 static function deactivate($network=false){delete_option('rewrite_rules');wp_clear_scheduled_hook('systaire_daily_cleanup');self::invalidate(); if($network&&is_multisite()) foreach(get_sites(['fields'=>'ids','number'=>0]) as $id){switch_to_blog($id);delete_option('rewrite_rules');wp_clear_scheduled_hook('systaire_daily_cleanup');restore_current_blog();}}
 static function upgrade(){
  // A release version is not a storage schema version. Do not run DDL on normal updates.
  self::$migration_failed=false;self::$migration_stage='';
  if((string)get_option(SYSTAIRE_Migration::SCHEMA_OPTION,'')===SYSTAIRE_Migration::SCHEMA_VERSION){
   if(get_option('systaire_version')!==self::VERSION){update_option('systaire_version',self::VERSION,false);SYSTAIRE_Analytics::schedule();}
   return;
  }
  self::$migration_failed=true;
  $owner=false;
  try{
   $owner=SYSTAIRE_Migration::acquire();
   if(!$owner){self::$migration_stage=SYSTAIRE_Migration::stage();return;}
   // Re-read the marker after taking the lock: a concurrent request may have finished.
   wp_cache_delete(SYSTAIRE_Migration::SCHEMA_OPTION,'options');wp_cache_delete('notoptions','options');
   if((string)get_option(SYSTAIRE_Migration::SCHEMA_OPTION,'')!==SYSTAIRE_Migration::SCHEMA_VERSION){
    if(!SYSTAIRE_Migration::run()){self::$migration_stage=SYSTAIRE_Migration::stage();return;}
    global $wpdb;
    $exists=SYSTAIRE_Migration::table_exists(SYSTAIRE_Analytics::table());
    if($wpdb->last_error){self::$migration_stage='table_check';return;}
    // 2.0.5 and 2.0.6 used the identical schema. Adopt an existing table without dbDelta.
    if(!$exists){
     SYSTAIRE_Analytics::install();
     if(!SYSTAIRE_Migration::table_exists(SYSTAIRE_Analytics::table())||$wpdb->last_error){self::$migration_stage='table_install';return;}
    }
    if(!SYSTAIRE_Migration::valid_table(SYSTAIRE_Analytics::table())){self::$migration_stage='table_schema';return;}
    // Invalidate routes and candidate IDs before committing completion; safe to repeat.
    self::invalidate_rewrites();self::invalidate();
    if(!SYSTAIRE_Migration::owns($owner)){self::$migration_stage='lock_lost';return;}
    update_option(SYSTAIRE_Migration::SCHEMA_OPTION,SYSTAIRE_Migration::SCHEMA_VERSION,false);
    if((string)get_option(SYSTAIRE_Migration::SCHEMA_OPTION,'')!==SYSTAIRE_Migration::SCHEMA_VERSION){self::$migration_stage='schema_marker';return;}
   }
   self::$migration_failed=false;
   update_option('systaire_version',self::VERSION,false);
   SYSTAIRE_Analytics::schedule();
  }catch(Throwable $e){self::$migration_failed=true;self::$migration_stage='exception';}
  finally{if($owner)SYSTAIRE_Migration::release($owner);}
 }
 static function sanitize($v){$v=is_array($v)?$v:[];$o=self::defaults();foreach(['llms','full','markdown','schema','faq_schema','article_schema','analytics'] as $k)$o[$k]=empty($v[$k])?0:1;foreach(['name','description'] as $k)$o[$k]=sanitize_textarea_field(is_string($v[$k]??null)?$v[$k]:'');$o['limit']=max(1,min(200,absint($v['limit']??50)));$o['retention']=max(7,min(365,absint($v['retention']??90)));$o['types']=array_values(array_intersect(array_keys(self::types()),array_filter((array)($v['types']??[]),'is_string')));$urls=[];foreach(preg_split('/\R/',is_string($v['profiles']??null)?$v['profiles']:'') as $u){$u=esc_url_raw(trim($u),['https','http']);if($u&&wp_parse_url($u,PHP_URL_HOST))$urls[]=$u;}$o['profiles']=implode("\n",array_slice(array_unique($urls),0,20));foreach(['training','search'] as $k)$o[$k]=in_array($v[$k]??'', ['inherit','allow','block'],true)?$v[$k]:'inherit';return $o;}
 static function clean($s){$s=html_entity_decode(wp_strip_all_tags(strip_shortcodes((string)$s),true),ENT_QUOTES,'UTF-8');return trim((string)preg_replace('/\s+/u',' ',$s));}
 static function md($s){return str_replace(['\\','[',']','<','>','*','_','`','#','|'],['\\\\','\\[','\\]','\\<','\\>','\\*','\\_','\\`','\\#','\\|'],self::clean($s));}
 static function url($u){return str_replace(['(',')',' '],['%28','%29','%20'],esc_url_raw($u,['http','https']));}
 static function eligible($p){
  if(self::$migration_failed || !$p || !get_option('blog_public') || $p->post_status!=='publish'||$p->post_password||!in_array($p->post_type,self::selected_types(),true)||get_post_meta($p->ID,'_systaire_exclude',true))return false;
  if((string)get_post_meta($p->ID,'_yoast_wpseo_meta-robots-noindex',true)==='1')return false;
  if(preg_match('/\bnosnippet\b/i',(string)get_post_meta($p->ID,'_yoast_wpseo_meta-robots-adv',true)))return false;$yo=get_option('wpseo_titles',[]); if(!empty($yo['noindex-'.$p->post_type]) && (string)get_post_meta($p->ID,'_yoast_wpseo_meta-robots-noindex',true)!=='2')return false;
  $r=get_post_meta($p->ID,'rank_math_robots',true); if(in_array('noindex',(array)$r,true)||in_array('nosnippet',(array)$r,true))return false;
  $rm=get_option('rank-math-options-titles',[]); if(!$r && array_intersect(['noindex','nosnippet'],(array)($rm['pt_'.$p->post_type.'_robots']??[])) && !empty($rm['pt_'.$p->post_type.'_custom_robots']))return false;
  if(get_post_meta($p->ID,'_seopress_robots_index',true)==='yes'||get_post_meta($p->ID,'_seopress_robots_snippet',true)==='yes')return false;
  $sp=get_option('seopress_titles_option_name',[]);if(!empty($sp['seopress_titles_single_titles'][$p->post_type]['noindex']))return false;
  if(function_exists('aioseo')){try{$a=aioseo();$m=$a->meta->metaData->getMetaData($p);if(!empty($m->robots_noindex)||!empty($m->robots_nosnippet))return false;$global=$a->options->searchAppearance->postTypes->{$p->post_type};if(!empty($global)&&isset($global->show)&&!$global->show)return false;}catch(Throwable $e){return false;}}
  if($p->post_type==='product'&&function_exists('wc_get_product')){$product=wc_get_product($p->ID);if(!$product||$product->get_catalog_visibility()==='hidden')return false;}return (bool)apply_filters('systron_ai_ready_include_post',true,$p);
 }
 static function candidates(){ $types=self::selected_types();if(!$types)return []; $ids=get_transient('systaire_candidate_ids');if(!is_array($ids)){$args=['post_type'=>$types,'post_status'=>'publish','has_password'=>false,'numberposts'=>min(1000,self::opts()['limit']*5),'orderby'=>'modified','order'=>'DESC','fields'=>'ids','suppress_filters'=>false];
 // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded priority lookup cached for ten minutes.
 $priority=get_posts(array_merge($args,['meta_key'=>'_systaire_priority','meta_value'=>'1','numberposts'=>200]));$ids=array_values(array_unique(array_merge($priority,get_posts($args))));set_transient('systaire_candidate_ids',$ids,10*MINUTE_IN_SECONDS);}return $ids; }
 static function posts(){ $ids=self::candidates();if(!$ids)return [];_prime_post_caches($ids,false,true);$posts=[];foreach($ids as $id){$p=get_post($id);if(self::eligible($p))$posts[]=$p;}usort($posts,function($a,$b){return (int)get_post_meta($b->ID,'_systaire_priority',true)<=>(int)get_post_meta($a->ID,'_systaire_priority',true);});return array_slice($posts,0,self::opts()['limit']); }
 /** The robots exclusion protocol is scoped to the public origin, not the WordPress directory. */
 static function origin(){ $u=wp_parse_url(home_url('/'));return $u['scheme'].'://'.$u['host'].(isset($u['port'])?':'.$u['port']:''); }
 static function robots_url(){return self::origin().'/robots.txt';}
 static function subdirectory(){return trim((string)wp_parse_url(home_url('/'),PHP_URL_PATH),'/')!=='';}
 static function discovery_title(){ $o=self::opts();foreach([$o['name'],get_bloginfo('name'),home_url('/')] as $name){$name=self::md($name);if($name!=='')return $name;}return 'WordPress'; }
 static function endpoint($type,$id=0){$paths=['llms'=>'llms.txt','full'=>'llms-full.txt','markdown'=>'ai-content/'.absint($id).'.md'];if(get_option('permalink_structure'))return home_url('/'.$paths[$type]);return add_query_arg(array_filter(['systaire_file'=>$type,'systaire_id'=>$id]),home_url('/'));}
 static function discovery($full=false){$o=self::opts();$out='# '.self::discovery_title()."\n\n> ".self::md($o['description']?:get_bloginfo('description'))."\n\n## Public content\n";foreach(self::posts() as $p){$url=self::url(get_permalink($p));if(!$url)continue;$title=self::md(get_the_title($p));$summary=self::md(wp_trim_words(self::clean($p->post_excerpt?:$p->post_content),35,'...'));$part=$full?"\n## [$title]($url)\n\n".SYSTAIRE_Content::markdown($p)."\n":"- [$title]($url)".($summary?': '.$summary:'')."\n";if(!$full && $o['markdown'])$part.='  - [Markdown]('.self::url(self::endpoint('markdown',$p->ID)).")\n";if(strlen($out)+strlen($part)>2*1024*1024)break;$out.=$part;}return $out;}
 static function serve(){ $f=get_query_var('systaire_file');if(!$f&&get_query_var('systron_llms'))$f='llms';if(!$f)return;if(!is_string($f)){status_header(404);nocache_headers();exit;}$o=self::opts();if($f==='llms'&&!self::generates_llms())return;$method=sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']??'GET'));if(!in_array($method,['GET','HEAD'],true)){status_header(405);header('Allow: GET, HEAD');nocache_headers();exit;}$p=$f==='markdown'?get_post(absint(get_query_var('systaire_id'))):null;$ok=get_option('blog_public')&&(($f==='llms'&&$o['llms'])||($f==='full'&&$o['full'])||($f==='markdown'&&$o['markdown']&&self::eligible($p)));if(!$ok){status_header(404);nocache_headers();exit;}status_header(200);nocache_headers();header('Content-Type: text/plain; charset=UTF-8');header('X-Systron-AI-Ready: '.self::VERSION);header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex');if($method==='GET'){
 // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text response with nosniff; HTML escaping would corrupt Markdown.
 echo $f==='markdown'?SYSTAIRE_Content::markdown($p):self::discovery($f==='full');
 }exit;}
 static function bots(){return ['search'=>['OAI-SearchBot','Claude-SearchBot','PerplexityBot'],'training'=>['GPTBot','ClaudeBot','Google-Extended']];}
 static function robot_groups($text){$groups=[];$agents=[];$rules=[];$seen=false;foreach(preg_split('/\R/',$text) as $line){$line=trim(explode('#',$line,2)[0]);if(preg_match('/^User-agent\s*:\s*(.+)$/i',$line,$m)){if($seen){$groups[]=['agents'=>$agents,'rules'=>$rules];$agents=[];$rules=[];$seen=false;}$agents[]=strtolower(trim($m[1]));}elseif(preg_match('/^(Allow|Disallow|Crawl-delay)\s*:\s*(.*)$/i',$line,$m)&&$agents){$rules[]=trim($m[1]).': '.trim($m[2]);$seen=true;}}if($agents)$groups[]=['agents'=>$agents,'rules'=>$rules];return $groups;}
 static function robots($out,$public){if(!$public||!get_option('blog_public')||self::subdirectory())return $out;$o=self::opts();$groups=self::robot_groups($out);$wild=[];$explicit=[];foreach($groups as $g){$explicit=array_merge($explicit,$g['agents']);if(in_array('*',$g['agents'],true))$wild=array_merge($wild,$g['rules']);}foreach(self::bots() as $k=>$bots){if($o[$k]==='inherit')continue;foreach($bots as $bot){if(in_array(strtolower($bot),$explicit,true))continue;$out.="\nUser-agent: $bot\n".($o[$k]==='block'?'Disallow: /':($wild?implode("\n",array_unique($wild)):'Disallow:'))."\n";}}return $out;}
 static function seo_providers(){
  $providers=[];
  foreach(['WPSEO_VERSION'=>'Yoast SEO','RANK_MATH_VERSION'=>'Rank Math','AIOSEO_VERSION'=>'All in One SEO','SEOPRESS_VERSION'=>'SEOPress','THE_SEO_FRAMEWORK_VERSION'=>'The SEO Framework'] as $constant=>$name)if(defined($constant))$providers[]=$name;
  return $providers;
 }
 static function seo_provider(){return (bool)self::seo_providers();}
 static function external_llms_provider(){
  if(defined('WPSEO_VERSION')&&!is_multisite()){
   $options=(array)get_option('wpseo',[]);
   if(in_array($options['enable_llms_txt']??false,[true,1,'1'],true))return 'Yoast SEO';
  }
  if(defined('RANK_MATH_VERSION')){
   $modules=(array)get_option('rank_math_modules',[]);
   if(array_intersect(['llms-txt','llms_txt','llms'],array_filter($modules,'is_string')))return 'Rank Math';
  }
  return '';
 }
 static function generates_llms(){return (bool)self::opts()['llms']&&self::external_llms_provider()===''&&(bool)apply_filters('systron_ai_ready_generate_llms',true);}
 static function jsonld($d){return '<script type="application/ld+json">'.wp_json_encode($d,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script>' . "\n";}
 static function schema(){ $o=self::opts();if(!get_option('blog_public')||self::seo_provider()||is_preview())return;if($o['schema']&&is_front_page()&&(!is_singular()||self::eligible(get_queried_object()))){$d=['@context'=>'https://schema.org','@type'=>'Organization','@id'=>home_url('/#organization'),'name'=>$o['name']?:get_bloginfo('name'),'url'=>home_url('/')];if($o['description'])$d['description']=$o['description'];if($o['profiles'])$d['sameAs']=explode("\n",$o['profiles']);$logo=wp_get_attachment_image_url(get_theme_mod('custom_logo'),'full');if($logo)$d['logo']=$logo;
 // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- jsonld() uses wp_json_encode with JSON_HEX_TAG, JSON_HEX_AMP, JSON_HEX_APOS and JSON_HEX_QUOT.
 echo self::jsonld($d);
}
 if($o['article_schema']&&is_singular('post')&&self::eligible($p=get_queried_object())){$d=['@context'=>'https://schema.org','@type'=>'BlogPosting','headline'=>get_the_title($p),'mainEntityOfPage'=>get_permalink($p),'datePublished'=>get_post_time(DATE_W3C,true,$p),'dateModified'=>get_post_modified_time(DATE_W3C,true,$p),'author'=>['@type'=>'Person','name'=>get_the_author_meta('display_name',$p->post_author)]];if($o['schema'])$d['publisher']=['@type'=>'Organization','@id'=>home_url('/#organization'),'name'=>$o['name']?:get_bloginfo('name')];if($img=get_the_post_thumbnail_url($p,'full'))$d['image']=$img;
 // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- jsonld() uses wp_json_encode with JSON_HEX_TAG, JSON_HEX_AMP, JSON_HEX_APOS and JSON_HEX_QUOT.
 echo self::jsonld($d);
}}
}

<?php
/**
 * Plugin Name: UA Forms
 * Plugin URI: https://uaserver.pp.ua/
 * Description: Visual form builder, reusable templates, secure submissions and Pro features.
 * Version: 1.0.0
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * Text Domain: ua-forms
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;
define('UAF_VERSION','1.0.0');
define('UAF_FILE',__FILE__);
define('UAF_PATH',plugin_dir_path(__FILE__));
define('UAF_URL',plugin_dir_url(__FILE__));

final class UA_Forms {
 const FORM='uaf_form'; const TEMPLATE='uaf_template'; const OPT='uaf_settings';
 private static $instance;
 public static function instance(){return self::$instance?:self::$instance=new self();}
 private function __construct(){
  add_action('init',[$this,'types']);
  add_action('admin_menu',[$this,'menu']);
  add_action('admin_enqueue_scripts',[$this,'admin_assets']);
  add_action('wp_enqueue_scripts',[$this,'front_register']);
  add_shortcode('ua_form',[$this,'shortcode']);
  add_action('wp_ajax_uaf_save',[$this,'save_form']);
  add_action('wp_ajax_uaf_template_save',[$this,'save_template']);
  add_action('wp_ajax_uaf_template_load',[$this,'load_template']);
  add_action('wp_ajax_uaf_submit',[$this,'submit']); add_action('wp_ajax_nopriv_uaf_submit',[$this,'submit']);
  add_action('admin_post_uaf_settings',[$this,'save_settings']);
  add_action('admin_post_uaf_refresh_price',[$this,'refresh_price']);
  add_action('uapm_pro_access_changed',[$this,'uapm_access_changed'],10,5);
  add_filter('plugin_action_links_'.plugin_basename(__FILE__),[$this,'action_links']);
 }
 public function types(){
  register_post_type(self::FORM,['labels'=>['name'=>'UA Forms','singular_name'=>'Form'],'public'=>false,'show_ui'=>false,'supports'=>['title']]);
  register_post_type(self::TEMPLATE,['labels'=>['name'=>'UA Form Templates','singular_name'=>'Template'],'public'=>false,'show_ui'=>false,'supports'=>['title']]);
  register_post_type('uaf_submission',['labels'=>['name'=>'UA Form Submissions','singular_name'=>'Submission'],'public'=>false,'show_ui'=>false,'supports'=>['title']]);
 }
 public function menu(){
  add_menu_page('UA Forms','UA Forms','manage_options','ua-forms',[$this,'builder'],'dashicons-feedback',26);
  add_submenu_page('ua-forms','Templates','Templates','manage_options','uaf-templates',[$this,'templates']);
  add_submenu_page('ua-forms','Submissions','Submissions','manage_options','uaf-submissions',[$this,'submissions']);
  add_submenu_page('ua-forms','Settings','Settings','manage_options','uaf-settings',[$this,'settings']);
 }
 public function action_links($links){array_unshift($links,'<a href="'.esc_url(admin_url('admin.php?page=ua-forms')).'">Build forms</a>');return $links;}
 public function admin_assets($hook){
  if(strpos($hook,'ua-forms')===false&&strpos($hook,'uaf-')===false)return;
  wp_enqueue_style('uaf-admin',UAF_URL.'assets/admin.css',[],UAF_VERSION);
  wp_enqueue_script('uaf-admin',UAF_URL.'assets/admin.js',['jquery','jquery-ui-sortable','jquery-ui-draggable','jquery-ui-droppable','jquery-ui-resizable'],UAF_VERSION,true);
  wp_localize_script('uaf-admin','UAFAdmin',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('uaf_admin'),'strings'=>['saved'=>'Saved','failed'=>'Could not save']]);
 }
 public function front_register(){
  wp_register_style('uaf-front',UAF_URL.'assets/front.css',[],UAF_VERSION);
  wp_register_script('uaf-front',UAF_URL.'assets/front.js',[],UAF_VERSION,true);
  wp_localize_script('uaf-front','UAFFront',['ajax'=>admin_url('admin-ajax.php')]);
 }
 private function settings_data(){ $s=get_option(self::OPT,[]);return wp_parse_args(is_array($s)?$s:[],['email'=>get_option('admin_email'),'freemius_product_id'=>'','freemius_plan_id'=>'','freemius_pricing_id'=>'','freemius_token'=>'','checkout_url'=>'','uapm_url'=>site_url(),'uapm_project_id'=>'','uapm_token'=>'','currency'=>'USD']);}
 private function forms(){return get_posts(['post_type'=>self::FORM,'post_status'=>'publish','numberposts'=>-1]);}
 private function schema($id){$v=get_post_meta($id,'_uaf_schema',true);return is_array($v)?$v:[];}
 private function is_local(){ $host=wp_parse_url(home_url(),PHP_URL_HOST);return in_array($host,['localhost','127.0.0.1','::1'],true)||substr((string)$host,-5)==='.test'||substr((string)$host,-6)==='.local';}
 private function is_pro(){return (bool)get_option('uaf_pro_active',false);}
 private function allowed_install(){
  if($this->is_local()||$this->is_pro())return true;
  $saved=get_option('uaf_free_site','');
  $host=strtolower((string)wp_parse_url(home_url(),PHP_URL_HOST));
  if(!$saved){update_option('uaf_free_site',$host,false);return true;}
  return hash_equals((string)$saved,$host);
 }
 public function builder(){
  if(!current_user_can('manage_options'))return;
  $id=absint($_GET['form']??0);$post=$id?get_post($id):null;$schema=$id?$this->schema($id):[];
  $templates=get_posts(['post_type'=>self::TEMPLATE,'numberposts'=>-1,'post_status'=>'publish']);
  ?>
  <div class="wrap uaf-admin"><h1>UA Forms <small>v<?php echo esc_html(UAF_VERSION); ?></small></h1>
  <?php if(!$this->allowed_install()):?><div class="notice notice-warning"><p><b>Free version is already activated on another website.</b> Localhost remains available. <a href="<?php echo esc_url($this->upgrade_url()); ?>">Upgrade to Pro</a></p></div><?php endif;?>
  <div class="uaf-toolbar"><label>Form name <input id="uaf-title" value="<?php echo esc_attr($post?$post->post_title:'New form'); ?>"></label><button class="button button-primary" id="uaf-save">Save form</button><button class="button" id="uaf-save-template">Save as template</button><span id="uaf-status"></span></div>
  <div class="uaf-builder"><aside class="uaf-panel"><h2>Fields</h2><p>Drag fields to the canvas.</p><div id="uaf-palette">
  <?php foreach(['text'=>'Text','textarea'=>'Text area','editor'=>'Rich text','email'=>'Email','phone'=>'Phone','number'=>'Number','url'=>'Website','radio'=>'Radio','checkbox'=>'Checkbox','select'=>'Dropdown','date'=>'Date','file'=>'File upload','image'=>'Image','viber'=>'Viber','telegram'=>'Telegram','heading'=>'Heading','paragraph'=>'Text block','divider'=>'Divider','calculator'=>'Calculator (Pro)','pagebreak'=>'New page (Pro)'] as $k=>$v):?><button class="uaf-palette-item" data-type="<?php echo esc_attr($k); ?>" type="button"><?php echo esc_html($v); ?><?php if(in_array($k,['calculator','pagebreak'],true))echo ' <em>PRO</em>';?></button><?php endforeach;?>
  </div><h3>Saved templates</h3><select id="uaf-template"><option value="">Choose template…</option><?php foreach($templates as $t):?><option value="<?php echo (int)$t->ID;?>"><?php echo esc_html($t->post_title);?></option><?php endforeach;?></select><button class="button" id="uaf-load-template">Load template</button></aside>
  <main class="uaf-panel"><div class="uaf-canvas-head"><b>Form layout</b><label>Columns <select id="uaf-columns"><?php for($i=1;$i<=4;$i++):?><option value="<?php echo $i;?>" <?php selected((int)get_post_meta($id,'_uaf_columns',true)?:2,$i);?>><?php echo $i;?></option><?php endfor;?></select></label></div><div id="uaf-fields" class="uaf-fields"></div></main>
  <aside class="uaf-panel"><h2>Field properties</h2><div id="uaf-properties"><p>Select a field to edit it.</p></div><hr><p><b>Embed</b></p><code id="uaf-shortcode"><?php echo $id?'[ua_form id="'.$id.'"]':'Save the form first';?></code></aside></div>
  <h2>Forms</h2><table class="widefat striped"><thead><tr><th>Name</th><th>Shortcode</th><th></th></tr></thead><tbody><?php foreach($this->forms() as $f):?><tr><td><?php echo esc_html($f->post_title);?></td><td><code>[ua_form id="<?php echo (int)$f->ID;?>"]</code></td><td><a href="<?php echo esc_url(admin_url('admin.php?page=ua-forms&form='.$f->ID));?>">Edit</a> | <a href="<?php echo esc_url(get_delete_post_link($f->ID));?>" onclick="return confirm('Delete this form?')">Delete</a></td></tr><?php endforeach;?></tbody></table></div>
  <script>window.UAFInitial=<?php echo wp_json_encode($schema);?>;window.UAFFormId=<?php echo (int)$id;?>;</script><?php
 }
 private function clean_schema($items){
  $allowed=['text','textarea','editor','email','phone','number','url','radio','checkbox','select','date','file','image','viber','telegram','heading','paragraph','divider','calculator','pagebreak'];$out=[];
  foreach(array_slice((array)$items,0,100) as $f){if(!is_array($f))continue;$type=sanitize_key($f['type']??'text');if(!in_array($type,$allowed,true))continue;if(in_array($type,['calculator','pagebreak'],true)&&!$this->is_pro())continue;
   $out[]=['key'=>sanitize_key($f['key']??wp_generate_password(9,false)),'type'=>$type,'label'=>sanitize_text_field($f['label']??ucfirst($type)),'required'=>!empty($f['required']),'placeholder'=>sanitize_text_field($f['placeholder']??''),'help'=>sanitize_text_field($f['help']??''),'width'=>min(100,max(10,absint($f['width']??100))),'height'=>min(800,max(30,absint($f['height']??100))),'options'=>array_map('sanitize_text_field',(array)($f['options']??[])),'default'=>sanitize_text_field($f['default']??''),'min'=>floatval($f['min']??0),'max'=>floatval($f['max']??100000),'step'=>max(0.01,floatval($f['step']??1)),'formula'=>sanitize_text_field($f['formula']??'')];
  }return $out;
 }
 public function save_form(){
  check_ajax_referer('uaf_admin','nonce');if(!current_user_can('manage_options'))wp_send_json_error(['message'=>'Forbidden'],403);
  if(!$this->allowed_install())wp_send_json_error(['message'=>'Free version is limited to one production website.'],403);
  $id=absint($_POST['id']??0);$title=sanitize_text_field(wp_unslash($_POST['title']??'New form'));$schema=$this->clean_schema(json_decode(wp_unslash($_POST['schema']??'[]'),true));
  $data=['post_type'=>self::FORM,'post_status'=>'publish','post_title'=>$title];if($id){$data['ID']=$id;$id=wp_update_post($data,true);}else $id=wp_insert_post($data,true);
  if(is_wp_error($id))wp_send_json_error(['message'=>$id->get_error_message()]);update_post_meta($id,'_uaf_schema',$schema);update_post_meta($id,'_uaf_columns',min(4,max(1,absint($_POST['columns']??2))));wp_send_json_success(['id'=>$id,'shortcode'=>'[ua_form id="'.$id.'"]']);
 }
 public function save_template(){
  check_ajax_referer('uaf_admin','nonce');if(!current_user_can('manage_options'))wp_send_json_error();
  $title=sanitize_text_field(wp_unslash($_POST['title']??'My template'));$schema=$this->clean_schema(json_decode(wp_unslash($_POST['schema']??'[]'),true));$id=wp_insert_post(['post_type'=>self::TEMPLATE,'post_status'=>'publish','post_title'=>$title],true);
  if(is_wp_error($id))wp_send_json_error();update_post_meta($id,'_uaf_schema',$schema);wp_send_json_success(['id'=>$id]);
 }
 public function load_template(){
  check_ajax_referer('uaf_admin','nonce');if(!current_user_can('manage_options'))wp_send_json_error(['message'=>'Forbidden'],403);
  $id=absint($_POST['id']??0);$p=get_post($id);if(!$p||$p->post_type!==self::TEMPLATE)wp_send_json_error(['message'=>'Template not found'],404);
  wp_send_json_success(['schema'=>$this->schema($id)]);
 }
 public function templates(){if(!current_user_can('manage_options'))return;echo '<div class="wrap"><h1>UA Forms templates</h1><p>Save a configured form as a reusable template from the builder. Templates are stored on this website.</p><p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ua-forms')).'">Open builder</a></p><ul>';foreach(get_posts(['post_type'=>self::TEMPLATE,'numberposts'=>-1]) as $t)echo '<li>'.esc_html($t->post_title).'</li>';echo '</ul></div>';}
 public function submissions(){if(!current_user_can('manage_options'))return;$items=get_posts(['post_type'=>'uaf_submission','numberposts'=>50,'post_status'=>'private']);echo '<div class="wrap"><h1>Form submissions</h1><table class="widefat striped"><thead><tr><th>Date</th><th>Form</th><th>Details</th></tr></thead><tbody>';foreach($items as $p)echo '<tr><td>'.esc_html($p->post_date).'</td><td>'.esc_html(get_post_meta($p->ID,'_uaf_form_title',true)).'</td><td><pre>'.esc_html(get_post_meta($p->ID,'_uaf_data',true)).'</pre></td></tr>';echo '</tbody></table></div>';}
 public function shortcode($atts){
  $a=shortcode_atts(['id'=>0],$atts);$id=absint($a['id']);$p=get_post($id);if(!$p||$p->post_type!==self::FORM)return '';$schema=$this->schema($id);if(!$schema)return '';
  wp_enqueue_style('uaf-front');wp_enqueue_script('uaf-front');$cols=min(4,max(1,absint(get_post_meta($id,'_uaf_columns',true)?:1)));
  ob_start();?><form class="uaf-form" data-form="<?php echo $id;?>" enctype="multipart/form-data"><div class="uaf-form-grid" style="--uaf-cols:<?php echo $cols;?>"><?php foreach($schema as $f)$this->front_field($f);?></div><div class="uaf-honeypot" aria-hidden="true"><label>Company<input name="uaf_company" tabindex="-1" autocomplete="off"></label></div><input type="hidden" name="form_id" value="<?php echo $id;?>"><input type="hidden" name="uaf_started" value="<?php echo time();?>"><button class="uaf-submit" type="submit">Send</button><div class="uaf-feedback" aria-live="polite"></div></form><?php return ob_get_clean();
 }
 private function front_field($f){
  $t=$f['type'];$k=sanitize_key($f['key']);$n='uaf_fields['.$k.']';$req=!empty($f['required'])?'required':'';$w=(int)$f['width'];$h=(int)$f['height'];
  if($t==='pagebreak'){if(!$this->is_pro())return;echo '<div class="uaf-page-break" data-page-break="1"></div>';return;}
  if(in_array($t,['heading','paragraph','divider'],true)){echo '<div class="uaf-item uaf-static" style="--uaf-width:'.$w.'%">'.($t==='heading'?'<h3>'.esc_html($f['label']).'</h3>':($t==='paragraph'?'<p>'.esc_html($f['label']).'</p>':'<hr>')).'</div>';return;}
  echo '<div class="uaf-item" style="--uaf-width:'.$w.'%;--uaf-height:'.$h.'px"><label>'.esc_html($f['label']).(!empty($f['required'])?' <span>*</span>':'').'</label>';
  $ph=esc_attr($f['placeholder']);$val=esc_attr($f['default']);
  if(in_array($t,['textarea','editor'],true))echo '<textarea name="'.esc_attr($n).'" placeholder="'.$ph.'" '.$req.'>'.esc_textarea($f['default']).'</textarea>';
  elseif(in_array($t,['radio','checkbox'],true)){foreach($f['options'] as $o)echo '<label class="uaf-choice"><input type="'.($t==='radio'?'radio':'checkbox').'" name="'.esc_attr($n).($t==='checkbox'?'[]':'').'" value="'.esc_attr($o).'" '.$req.'> '.esc_html($o).'</label>';}
  elseif($t==='select'){echo '<select name="'.esc_attr($n).'" '.$req.'><option value="">Choose…</option>';foreach($f['options'] as $o)echo '<option value="'.esc_attr($o).'">'.esc_html($o).'</option>';echo '</select>';}
  elseif(in_array($t,['file','image'],true))echo '<input type="file" name="'.esc_attr($n).'" '.($t==='image'?'accept="image/jpeg,image/png,image/webp"':'').' '.$req.'>';
  elseif($t==='calculator'&&$this->is_pro())echo '<input type="number" name="'.esc_attr($n).'" data-uaf-calculator="'.esc_attr($f['formula']).'" min="'.esc_attr($f['min']).'" max="'.esc_attr($f['max']).'" step="'.esc_attr($f['step']).'" '.$req.'>';
  else{$type=in_array($t,['email','number','date','url'],true)?$t:'text';echo '<input type="'.esc_attr($type).'" name="'.esc_attr($n).'" value="'.$val.'" placeholder="'.$ph.'" '.($t==='phone'||$t==='viber'||$t==='telegram'?'data-uaf-phone="1"':'').' '.$req.'>';}
  if($f['help'])echo '<small>'.esc_html($f['help']).'</small>';if(in_array($t,['viber','telegram'],true))echo '<a class="uaf-contact-link" data-contact="'.esc_attr($t).'" href="#">Open '.esc_html(ucfirst($t)).'</a>';echo '</div>';
 }
 public function submit(){
  $id=absint($_POST['form_id']??0);$schema=$this->schema($id);if(!$schema)wp_send_json_error(['message'=>'Invalid form.']);
  if(!empty($_POST['uaf_company']))wp_send_json_error(['message'=>'Spam blocked.']);
  $started=absint($_POST['uaf_started']??0);if(!$started||time()-$started<3)wp_send_json_error(['message'=>'Please wait and try again.']);
  $ip=$_SERVER['REMOTE_ADDR']??'unknown';$rk='uaf_rl_'.md5($ip.'|'.$id);$hits=(int)get_transient($rk);if($hits>=5)wp_send_json_error(['message'=>'Too many requests. Try again later.']);set_transient($rk,$hits+1,HOUR_IN_SECONDS);
  $input=(array)wp_unslash($_POST['uaf_fields']??[]);$data=[];$files=[];
  foreach($schema as $f){$t=$f['type'];$k=$f['key'];if(in_array($t,['heading','paragraph','divider','pagebreak'],true))continue;$v=$input[$k]??'';if(is_array($v))$v=implode(', ',array_map('sanitize_text_field',$v));else $v=sanitize_textarea_field($v);if(!empty($f['required'])&&$v==='')wp_send_json_error(['message'=>'Required: '.$f['label']]);if($t==='email'&&$v&&!is_email($v))wp_send_json_error(['message'=>'Invalid email: '.$f['label']]);$data[$f['label']]=$v;}
  if(!empty($_FILES['uaf_fields']['name'])){foreach($_FILES['uaf_fields']['name'] as $key=>$name){if(!$name)continue;$f=['name'=>$name,'type'=>$_FILES['uaf_fields']['type'][$key],'tmp_name'=>$_FILES['uaf_fields']['tmp_name'][$key],'error'=>$_FILES['uaf_fields']['error'][$key],'size'=>$_FILES['uaf_fields']['size'][$key]];if($f['error']!==UPLOAD_ERR_OK||$f['size']>5*1024*1024)wp_send_json_error(['message'=>'File exceeds 5 MB or upload failed.']);$check=wp_check_filetype_and_ext($f['tmp_name'],$f['name']);if(!in_array($check['ext'],['jpg','jpeg','png','webp','pdf','doc','docx'],true))wp_send_json_error(['message'=>'File type not allowed.']);require_once ABSPATH.'wp-admin/includes/file.php';$up=wp_handle_upload($f,['test_form'=>false]);if(!empty($up['url']))$files[]=$up['url'];}}
  $s=$this->settings_data();$to=sanitize_email($s['email']);if(!is_email($to))$to=get_option('admin_email');$body="Form: ".get_the_title($id)."\nSite: ".home_url()."\n\n";foreach($data as $k=>$v)$body.=$k.": ".$v."\n";if($files)$body.="\nFiles:\n".implode("\n",$files);$sent=wp_mail($to,'New form submission: '.get_the_title($id),$body,['Content-Type: text/plain; charset=UTF-8']);
  if(!$sent)wp_send_json_error(['message'=>'Mail could not be sent by this server.']);
  $sid=wp_insert_post(['post_type'=>'uaf_submission','post_status'=>'private','post_title'=>'Submission '.current_time('mysql')]);if($sid&&!is_wp_error($sid)){update_post_meta($sid,'_uaf_form_title',get_the_title($id));update_post_meta($sid,'_uaf_data',wp_json_encode(['fields'=>$data,'files'=>$files],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));}
  wp_send_json_success(['message'=>'Thank you! Your message has been sent.']);
 }
 public function settings(){
  if(!current_user_can('manage_options'))return;$s=$this->settings_data();$price=$this->get_price();$pro=$this->is_pro();?>
  <div class="wrap uaf-admin"><h1>UA Forms — Settings</h1><form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><?php wp_nonce_field('uaf_settings');?><input type="hidden" name="action" value="uaf_settings"><h2>Email delivery</h2><table class="form-table"><tr><th>Notification email</th><td><input class="regular-text" type="email" name="email" value="<?php echo esc_attr($s['email']);?>" required><p class="description">Uses WordPress wp_mail(). No additional form plugin or mail API is required. Actual delivery depends on your hosting mail service.</p></td></tr></table><h2>Freemius — Pro plan</h2><p>One Pro plan. Configure product and plan in Freemius; the displayed price is fetched from the Freemius API.</p><table class="form-table">
  <?php foreach(['freemius_product_id'=>'Product ID','freemius_plan_id'=>'Plan ID','freemius_pricing_id'=>'Pricing ID','freemius_token'=>'Product API Bearer token','checkout_url'=>'Hosted checkout URL (optional override)'] as $k=>$label):?><tr><th><?php echo esc_html($label);?></th><td><input class="regular-text" <?php echo $k==='freemius_token'?'type="password" autocomplete="new-password"':'type="text"';?> name="<?php echo esc_attr($k);?>" value="<?php echo esc_attr($s[$k]);?>"></td></tr><?php endforeach;?>
  </table><h2>UA Project Manager</h2><table class="form-table"><?php foreach(['uapm_url'=>'Manager site URL','uapm_project_id'=>'UA Project Manager project ID','uapm_token'=>'Integration token'] as $k=>$label):?><tr><th><?php echo esc_html($label);?></th><td><input class="regular-text" type="<?php echo $k==='uapm_token'?'password':'text';?>" name="<?php echo esc_attr($k);?>" value="<?php echo esc_attr($s[$k]);?>"></td></tr><?php endforeach;?></table><p><button class="button button-primary">Save settings</button></p></form>
  <hr><h2>Plan and upgrade</h2><div class="uaf-pro-card"><h3><?php echo $pro?'UA Forms Pro active':'UA Forms Free';?></h3><p>Free: visual form builder, reusable templates, email notifications, contact fields and spam protection. Free license: one production website plus localhost.</p><p>Pro: unlimited websites, calculator fields and multi-page forms.</p><p><b>Price:</b> <?php echo $price?esc_html($this->format_price($price)):'Not synced — configure Freemius API credentials.';?></p><a class="button button-primary" href="<?php echo esc_url($this->upgrade_url());?>" target="_blank" rel="noopener">Upgrade to Pro</a> <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=uaf_refresh_price'),'uaf_refresh_price'));?>">Refresh price</a></div></div><?php
 }
 public function save_settings(){
  if(!current_user_can('manage_options'))wp_die('Forbidden');check_admin_referer('uaf_settings');$old=$this->settings_data();$s=$old;
  foreach(['freemius_product_id','freemius_plan_id','freemius_pricing_id','freemius_token','checkout_url','uapm_url','uapm_project_id','uapm_token'] as $k){if(isset($_POST[$k])&&($_POST[$k]!==''||$k!=='freemius_token'))$s[$k]=$k==='checkout_url'||$k==='uapm_url'?esc_url_raw(wp_unslash($_POST[$k])):sanitize_text_field(wp_unslash($_POST[$k]));}
  $s['email']=sanitize_email(wp_unslash($_POST['email']??get_option('admin_email')));update_option(self::OPT,$s,false);delete_transient('uaf_freemius_price');wp_safe_redirect(admin_url('admin.php?page=uaf-settings&updated=1'));exit;
 }
 private function get_price(){
  $cached=get_transient('uaf_freemius_price');if(is_array($cached))return $cached;$s=$this->settings_data();if(!$s['freemius_product_id']||!$s['freemius_plan_id']||!$s['freemius_token'])return false;
  $url='https://api.freemius.com/v1/products/'.rawurlencode($s['freemius_product_id']).'/plans/'.rawurlencode($s['freemius_plan_id']).'/pricing.json';
  if($s['freemius_pricing_id'])$url='https://api.freemius.com/v1/products/'.rawurlencode($s['freemius_product_id']).'/plans/'.rawurlencode($s['freemius_plan_id']).'/pricing/'.rawurlencode($s['freemius_pricing_id']).'.json';
  $r=wp_remote_get($url,['timeout'=>15,'headers'=>['Accept'=>'application/json','Authorization'=>'Bearer '.$s['freemius_token'],'User-Agent'=>'UA-Forms/'.UAF_VERSION]]);
  if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)return false;$json=json_decode(wp_remote_retrieve_body($r),true);$p=$json['pricing']??($json['pricings'][0]??($json[0]??[]));if(!$p)return false;
  $amount=null;$cycle='annual';foreach(['annual_price','lifetime_price','monthly_price'] as $k){if(isset($p[$k])&&$p[$k]!==null&&(float)$p[$k]>0){$amount=(float)$p[$k];$cycle=str_replace('_price','',$k);break;}}
  if(!$amount)return false;$currency=strtoupper($p['currency']??'USD');$result=['amount'=>$amount,'currency'=>$currency,'cycle'=>$cycle,'updated'=>time()];
  if($currency==='USD'){$fx=$this->usd_uah_rate();if($fx)$result['uah']=round($amount*$fx,2);}
  set_transient('uaf_freemius_price',$result,6*HOUR_IN_SECONDS);return $result;
 }
 private function usd_uah_rate(){ $cached=get_transient('uaf_usd_uah');if($cached)return (float)$cached;$r=wp_remote_get('https://bank.gov.ua/NBUStatService/v1/statdirectory/exchange?valcode=USD&json',['timeout'=>10]);if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)return 0;$j=json_decode(wp_remote_retrieve_body($r),true);$rate=(float)($j[0]['rate']??0);if($rate>0)set_transient('uaf_usd_uah',$rate,12*HOUR_IN_SECONDS);return $rate;}
 private function format_price($p){$s=number_format_i18n($p['amount'],2).' '.esc_html($p['currency']);if(!empty($p['uah']))$s.=' (≈ '.number_format_i18n($p['uah'],2).' грн)';return $s.($p['cycle']==='annual'?' / year':($p['cycle']==='monthly'?' / month':' one-time'));}
 private function upgrade_url(){ $s=$this->settings_data();if($s['checkout_url'])return $s['checkout_url'];if($s['freemius_product_id']&&$s['freemius_plan_id'])return 'https://checkout.freemius.com/product/'.rawurlencode($s['freemius_product_id']).'/plan/'.rawurlencode($s['freemius_plan_id']).'/';return 'https://uaserver.pp.ua/';}
 public function refresh_price(){if(!current_user_can('manage_options'))wp_die('Forbidden');check_admin_referer('uaf_refresh_price');delete_transient('uaf_freemius_price');$this->get_price();wp_safe_redirect(admin_url('admin.php?page=uaf-settings'));exit;}
 public function uapm_access_changed($project_id,$target,$type,$active,$payment_id){$s=$this->settings_data();if((int)$s['uapm_project_id']!==(int)$project_id)return;$host=strtolower((string)wp_parse_url(home_url(),PHP_URL_HOST));$target=strtolower((string)$target);if($type==='domain'&&$target===$host)update_option('uaf_pro_active',(bool)$active,false);}
}
add_action('plugins_loaded',function(){UA_Forms::instance();});
register_activation_hook(__FILE__,function(){add_option('uaf_free_site',strtolower((string)wp_parse_url(home_url(),PHP_URL_HOST)),'','no');});

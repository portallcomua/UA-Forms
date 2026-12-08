<?php
/**
 * Plugin Name: UA Forms
 * Plugin URI: https://uaserver.pp.ua/
 * Description: Visual form builder, reusable templates, secure submissions and Pro features.
 * Version: 2.0.0
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * Text Domain: ua-forms
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */
if (!defined('ABSPATH')) exit;
define('UAF_VERSION','2.0.0');
define('UAF_FILE',__FILE__);
define('UAF_PATH',plugin_dir_path(__FILE__));
define('UAF_URL',plugin_dir_url(__FILE__));

require_once UAF_PATH . 'includes/class-uaf-i18n.php';
require_once UAF_PATH . 'includes/class-uaf-integrations.php';
require_once UAF_PATH . 'includes/class-uaf-schema.php';
require_once UAF_PATH . 'includes/class-uaf-templates.php';
require_once UAF_PATH . 'includes/class-uaf-mailer.php';
require_once UAF_PATH . 'includes/class-uaf-renderer.php';
require_once UAF_PATH . 'includes/class-uaf-subscriptions.php';
require_once UAF_PATH . 'includes/class-uaf-builder.php';
require_once UAF_PATH . 'includes/class-uaf-widget.php';

final class UA_Forms {
 const FORM='uaf_form'; const TEMPLATE='uaf_template'; const SUBSCRIBER='uaf_subscriber'; const OPT='uaf_settings';
 private static $instance;
 public static function instance(){return self::$instance?:self::$instance=new self();}
 private function __construct(){
  add_action('init',[$this,'types']);
  add_action('init',[$this,'seed_default_templates'],40);
  add_action('init',array('UAF_Widget','register_block'));
  add_action('widgets_init',array('UAF_Widget','register_widget'));
  add_action('init',[$this,'register_paybox_service'],30);
  add_action('admin_menu',[$this,'menu']);
  add_action('admin_enqueue_scripts',[$this,'admin_assets']);
  add_action('wp_enqueue_scripts',[$this,'front_register']);
  add_shortcode('ua_form',array('UAF_Renderer','shortcode'));
  add_action('wp_ajax_uaf_save',array('UAF_Builder','save_form'));
  add_action('wp_ajax_uaf_template_save',array('UAF_Builder','save_template'));
  add_action('wp_ajax_uaf_template_load',array('UAF_Builder','load_template'));
  add_action('wp_ajax_uaf_template_update',array('UAF_Builder','update_template'));
  add_action('admin_post_uaf_delete_template',array('UAF_Builder','delete_template'));
  add_action('admin_post_uaf_bulk_delete_submissions',[$this,'bulk_delete_submissions']);
  add_action('admin_post_uaf_export_submissions',[$this,'export_submissions']);
  add_action('admin_post_uaf_download_file',array('UAF_Mailer','download_submission_file'));
  add_action('wp_ajax_uaf_subscription_terms',array('UAF_Builder','subscription_terms'));
  add_action('wp_ajax_uaf_check_dependencies',array('UAF_Builder','check_dependencies'));
  add_action('wp_ajax_uaf_submit',array('UAF_Mailer','handle_submission')); add_action('wp_ajax_nopriv_uaf_submit',array('UAF_Mailer','handle_submission'));
  add_action('admin_post_uaf_settings',[$this,'save_settings']);
  add_action('admin_post_uaf_refresh_projects',[$this,'refresh_projects']);
  add_action('admin_post_uaf_check_updates',[$this,'check_updates']);
  add_action('admin_post_uaf_refresh_price',[$this,'refresh_price']);
  add_action('uapm_pro_access_changed',[$this,'uapm_access_changed'],10,5);
  add_filter('plugin_action_links_'.plugin_basename(__FILE__),[$this,'action_links']);
  if(file_exists(UAF_PATH.'includes/class-uaf-github-updater.php')){require_once UAF_PATH.'includes/class-uaf-github-updater.php';if(class_exists('UAF_GitHub_Updater'))UAF_GitHub_Updater::instance();}
 }
 public function types(){
  register_post_type(self::FORM,['labels'=>['name'=>'UA Forms','singular_name'=>'Form'],'public'=>false,'show_ui'=>false,'supports'=>['title']]);
  register_post_type(self::TEMPLATE,['labels'=>['name'=>'UA Form Templates','singular_name'=>'Template'],'public'=>false,'show_ui'=>false,'supports'=>['title']]);
  register_post_type('uaf_submission',['labels'=>['name'=>'UA Form Submissions','singular_name'=>'Submission'],'public'=>false,'show_ui'=>false,'supports'=>['title']]);
  register_post_type(self::SUBSCRIBER,['labels'=>['name'=>'UA Forms Subscribers','singular_name'=>'Subscriber'],'public'=>false,'show_ui'=>false,'supports'=>['title']]);
 }

 public function seed_default_templates(){ UAF_Templates::seed(); }
 public function menu(){
  $uk=strpos(strtolower(get_locale()),'uk')===0;
  add_menu_page('UA Forms','UA Forms','manage_options','ua-forms',[$this,'builder'],'dashicons-feedback',26);
  add_submenu_page('ua-forms',$uk?'Шаблони':'Templates',$uk?'Шаблони':'Templates','manage_options','uaf-templates',[$this,'templates']);
  add_submenu_page('ua-forms',$uk?'Заявки':'Submissions',$uk?'Заявки':'Submissions','manage_options','uaf-submissions',[$this,'submissions']);
  add_submenu_page('ua-forms',$uk?'Налаштування':'Settings',$uk?'Налаштування':'Settings','manage_options','uaf-settings',[$this,'settings']);
  add_submenu_page('ua-forms',$uk?'Підписники':'Subscribers',$uk?'Підписники':'Subscribers','manage_options','uaf-subscribers',[$this,'subscribers']);
 }
 public function action_links($links){$label=strpos(strtolower(get_locale()),'uk')===0?'Створити форми':'Build forms';array_unshift($links,'<a href="'.esc_url(admin_url('admin.php?page=ua-forms')).'">'.esc_html($label).'</a>');return $links;}
 public function admin_assets($hook){
  if(strpos($hook,'ua-forms')===false&&strpos($hook,'uaf-')===false)return;
  wp_enqueue_media();
  wp_enqueue_style('uaf-admin',UAF_URL.'assets/admin.css',[],UAF_VERSION);
  wp_enqueue_script('uaf-admin',UAF_URL.'assets/builder-v2.js',['jquery','jquery-ui-sortable','jquery-ui-draggable','jquery-ui-droppable'],UAF_VERSION,true);
  wp_localize_script('uaf-admin','UAFAdmin',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('uaf_admin'),'language'=>strpos(strtolower(get_locale()),'uk')===0?'uk':'en','strings'=>['saved'=>'Saved','failed'=>'Could not save'],'previewUrl'=>admin_url('admin.php?page=ua-forms')]);
 }
 public function front_register(){
  wp_register_style('uaf-front',UAF_URL.'assets/front.css',[],UAF_VERSION);
  wp_register_script('uaf-front',UAF_URL.'assets/front.js',[],UAF_VERSION,true);
  wp_localize_script('uaf-front','UAFFront',['ajax'=>admin_url('admin-ajax.php'),'language'=>strpos(strtolower(get_locale()),'uk')===0?'uk':'en']);
 }

 private function message($en,$uk){return uaf_t($uk,$en);}
 private function settings_data(){ $s=get_option(self::OPT,[]);return wp_parse_args(is_array($s)?$s:[],['email'=>get_option('admin_email'),'uapm_mode'=>'auto','uapm_hub_url'=>'https://uaserver.pp.ua']);}
 private function forms(){return get_posts(['post_type'=>self::FORM,'post_status'=>'publish','numberposts'=>-1]);}
 private function schema($id){
  $v=get_post_meta($id,'_uaf_schema',true);
  if(is_array($v)&&isset($v['version'])&&isset($v['blocks']))return UAF_Schema::flatten($v);
  return is_array($v)?$v:[];
 }
 private function raw_schema($id){
  $v=get_post_meta($id,'_uaf_schema',true);
  return UAF_Schema::normalize($v,get_post_meta($id,'_uaf_columns',true)?:2);
 }
 public function register_paybox_service(){ $this->paybox_service(); }
 private function paybox_service(){
  if(function_exists('UAPM\PayBox\upb_register_service')){
   \UAPM\PayBox\upb_register_service('ua-forms','UA Forms',['description'=>'UA Forms Pro — complete form builder with Pay Box integration and GitHub updates.','enabled'=>1]);
   return function_exists('UAPM\PayBox\upb_get_service')?\UAPM\PayBox\upb_get_service('ua-forms'):null;
  }
  return null;
 }
 private function paybox_service_id(){return function_exists('UAPM\PayBox\upb_service_id')?(int)\UAPM\PayBox\upb_service_id('ua-forms'):0;}
 public function builder(){
  if(!current_user_can('manage_options'))return;
  $id=absint($_GET['form']??0);
  $template_id=absint($_GET['edit_template']??$_GET['use_template']??0);
  $template_post=$template_id?get_post($template_id):null;
  if(!$template_post||$template_post->post_type!==self::TEMPLATE)$template_post=null;
  $is_template_edit=$template_post&&isset($_GET['edit_template'])&&!get_post_meta($template_id,'_uaf_builtin_key',true);
  if(isset($_GET['edit_template'])&&!$is_template_edit)$template_post=null;
  $post=$id?get_post($id):$template_post;
  $schema=$id?$this->schema($id):($template_post?$this->schema($template_id):[]);
  $initial_schema=$id?$this->raw_schema($id):($template_post?$this->raw_schema($template_id):UAF_Schema::normalize(array()));
  $initial_settings=$id?UAF_Mailer::sanitize_settings(get_post_meta($id,'_uaf_form_settings',true)):($template_post?UAF_Mailer::sanitize_settings(get_post_meta($template_id,'_uaf_form_settings',true)):UAF_Mailer::sanitize_settings(array()));
  if(!empty($_GET['uaf_preview'])&&$post&&$post->post_type===self::FORM){$this->front_register();echo '<div class="wrap"><h1>'.esc_html($post->post_title).' — '.esc_html($this->message('Preview','Попередній перегляд')).'</h1><p><a class="button" href="'.esc_url(admin_url('admin.php?page=ua-forms&form='.$id)).'">'.esc_html($this->message('Back to builder','Повернутися до конструктора')).'</a></p>';echo do_shortcode('[ua_form id="'.$id.'"]');echo '</div>';return;}
  ob_start();
  $templates=get_posts(['post_type'=>self::TEMPLATE,'numberposts'=>-1,'post_status'=>'publish']);
  ?>
  <div class="wrap uaf-admin"><h1>UA Forms <small>v<?php echo esc_html(UAF_VERSION); ?></small></h1>
  <?php if($id||$template_post): foreach(UAF_Integrations::check_dependencies(array('schema'=>$id?$this->raw_schema($id):$initial_schema,'settings'=>$id?get_post_meta($id,'_uaf_form_settings',true):get_post_meta($template_id,'_uaf_form_settings',true))) as $dependency): ?><div class="notice notice-warning"><p><?php echo esc_html($dependency['message']); ?> <a href="<?php echo esc_url($dependency['install_url']); ?>"><?php echo esc_html($this->message('Install / connect','Встановити / підключити')); ?></a> · <a href="<?php echo esc_url($dependency['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($this->message('Details','Детальніше')); ?></a></p></div><?php endforeach; endif; ?>
  <div id="uaf-builder-dependencies"></div><div class="uaf-toolbar"><label><?php echo esc_html($this->message('Form name','Назва форми')); ?> <input id="uaf-title" value="<?php echo esc_attr($post?$post->post_title:$this->message('New form','Нова форма')); ?>"></label><button class="button button-primary" id="uaf-save"><?php echo esc_html($is_template_edit?$this->message('Save template','Зберегти шаблон'):$this->message('Save form','Зберегти форму')); ?></button><?php if(!$is_template_edit): ?><button class="button" id="uaf-preview"><?php echo esc_html($this->message('Preview','Попередній перегляд')); ?></button><button class="button" id="uaf-save-template"><?php echo esc_html($this->message('Save as template','Зберегти як шаблон')); ?></button><?php endif; ?><span id="uaf-status" role="status"></span></div>
  <div class="uaf-builder"><aside class="uaf-panel"><h2><?php echo esc_html($this->message('Fields','Поля')); ?></h2><p><?php echo esc_html($this->message('Click a field or drag it to the form. The ? icon explains each field.','Додавайте поля натисканням або перетягуванням. Іконка ? пояснює призначення поля.')); ?></p><div id="uaf-palette">
  <?php $palette_hints=['heading'=>uaf_t('Заголовок секції без поля введення.','Section title; no visitor input.'),'divider'=>uaf_t('Горизонтальний роздільник між частинами форми.','Horizontal separator between form sections.'),'subscription'=>uaf_t('Email-підписка з підтвердженням та вибором джерела контенту.','Email subscription with confirmation and a selected content source.'),'project_select'=>uaf_t('Список активних проєктів із підключеного UA Project Manager.','Active projects from the connected UA Project Manager.'),'pagebreak'=>uaf_t('Починає наступний крок багатосторінкової форми.','Starts the next step of a multi-page form.'),'image_display'=>uaf_t('Показує зображення з медіатеки WordPress.','Displays an image from the WordPress Media Library.')]; foreach(['text'=>uaf_t('Текст','Text'),'textarea'=>uaf_t('Багаторядковий текст','Text area'),'email'=>'Email','phone'=>uaf_t('Телефон','Phone'),'number'=>uaf_t('Число','Number'),'url'=>uaf_t('Вебсайт','Website'),'project_select'=>uaf_t('Проєкт','Project'),'radio'=>uaf_t('Перемикачі','Radio buttons'),'checkbox'=>uaf_t('Прапорці','Checkboxes'),'select'=>uaf_t('Випадаючий список','Dropdown'),'date'=>uaf_t('Дата','Date'),'file'=>uaf_t('Файл','File upload'),'image'=>uaf_t('Зображення','Image upload'),'editor'=>uaf_t('Форматований текст','Rich text'),'image_display'=>uaf_t('Зображення з медіатеки','Media Library image'),'viber'=>'Viber','telegram'=>'Telegram','heading'=>uaf_t('Заголовок','Heading'),'paragraph'=>uaf_t('Текстовий блок','Text block'),'divider'=>uaf_t('Розділювач','Divider'),'calculator'=>uaf_t('Калькулятор','Calculator'),'subscription'=>uaf_t('Підписка','Subscription')] as $k=>$v):?><button class="uaf-palette-item" data-type="<?php echo esc_attr($k); ?>" type="button"><span><?php echo esc_html($v); ?></span><span class="uaf-palette-help" title="<?php echo esc_attr($palette_hints[$k]??uaf_t('Додає це поле до форми.','Adds this field to the form.')); ?>" aria-label="<?php echo esc_attr(uaf_t('Підказка','Help')); ?>">?</span></button><?php endforeach;?>
  </div><h3><?php echo esc_html($this->message('Templates','Шаблони')); ?></h3><div class="uaf-template-gallery"><?php foreach($templates as $t):$ts=$this->schema($t->ID);$raw_ts=$this->raw_schema($t->ID);?><button type="button" class="uaf-template-preview" data-title="<?php echo esc_attr($t->post_title);?>" data-schema="<?php echo esc_attr(wp_json_encode($raw_ts));?>" data-settings="<?php echo esc_attr(wp_json_encode(UAF_Mailer::sanitize_settings(get_post_meta($t->ID,'_uaf_form_settings',true))));?>"><span class="uaf-template-thumb"><?php foreach(array_slice($ts,0,5) as $tf):$ft=$tf['type']??'text';if($ft==='heading'):?><b class="uaf-thumb-heading"><?php echo esc_html($tf['label']??uaf_t('Заголовок','Heading'));?></b><?php elseif($ft==='paragraph'):?><small class="uaf-thumb-paragraph"><?php echo esc_html(wp_trim_words($tf['label']??uaf_t('Текст','Text'),5));?></small><?php elseif($ft==='divider'):?><hr class="uaf-thumb-divider"><?php else:?><span class="uaf-thumb-field"><small><?php echo esc_html($tf['label']??uaf_t('Поле','Field'));?></small><i class="uaf-thumb-control"></i></span><?php endif;endforeach;?></span><strong><?php echo esc_html($t->post_title);?></strong><small><?php echo esc_html(count($ts).' '.$this->message('fields','полів'));?></small></button><?php endforeach;?></div></aside>
  <main class="uaf-panel"><div class="uaf-canvas-head"><b><?php echo esc_html($this->message('Form layout','Макет форми')); ?></b><button type="button" class="button" id="uaf-add-block">+ <?php echo esc_html($this->message('Add block','Додати блок')); ?></button></div><div id="uaf-fields" class="uaf-fields"></div></main>
  <aside class="uaf-panel"><h2><?php echo esc_html($this->message('Field properties','Властивості поля')); ?></h2><div id="uaf-properties"><p><?php echo esc_html($this->message('Select a field to edit it.','Оберіть поле для редагування.')); ?></p></div><hr><h2><?php echo esc_html($this->message('Form settings','Налаштування форми')); ?></h2><div id="uaf-form-settings"></div><hr><p><b><?php echo esc_html($this->message('Embed','Вставлення')); ?></b></p><code id="uaf-shortcode"><?php echo $id?'[ua_form id="'.$id.'"]':esc_html($this->message('Save the form first','Спочатку збережіть форму'));?></code> <button type="button" class="button uaf-copy-shortcode" data-copy-shortcode="<?php echo esc_attr($id?'[ua_form id="'.$id.'"]':''); ?>"><?php echo esc_html($this->message('Copy','Копіювати')); ?></button></aside></div>
  <h2><?php echo esc_html($this->message('Forms','Форми')); ?></h2><table class="widefat striped"><thead><tr><th><?php echo esc_html($this->message('Name','Назва')); ?></th><th><?php echo esc_html($this->message('Shortcode','Шорткод')); ?></th><th><?php echo esc_html($this->message('Dependencies','Залежності')); ?></th><th></th></tr></thead><tbody id="uaf-forms-list"><?php foreach($this->forms() as $f):?><tr data-form-id="<?php echo (int)$f->ID;?>"><td class="uaf-list-name"><?php echo esc_html($f->post_title);?></td><td><code class="uaf-list-shortcode">[ua_form id="<?php echo (int)$f->ID;?>"]</code> <button type="button" class="button-link uaf-copy-shortcode" data-copy-shortcode="<?php echo esc_attr('[ua_form id="'.$f->ID.'"]'); ?>"><?php echo esc_html($this->message('Copy','Копіювати')); ?></button></td><td class="uaf-list-dependencies"><?php $row_dependencies=UAF_Integrations::check_dependencies(array('schema'=>$this->raw_schema($f->ID),'settings'=>get_post_meta($f->ID,'_uaf_form_settings',true))); if($row_dependencies): foreach($row_dependencies as $row_dependency): ?><span class="uaf-dependency-warning"><?php echo esc_html($row_dependency['message']); ?></span> <a href="<?php echo esc_url($row_dependency['install_url']); ?>"><?php echo esc_html($this->message('Install','Встановити')); ?></a><br><?php endforeach; else: ?>—<?php endif; ?></td><td><a class="uaf-list-edit" href="<?php echo esc_url(admin_url('admin.php?page=ua-forms&form='.$f->ID));?>"><?php echo esc_html($this->message('Edit','Редагувати')); ?></a> | <a href="<?php echo esc_url(get_delete_post_link($f->ID));?>" onclick="return confirm('<?php echo esc_js($this->message('Delete this form?','Видалити цю форму?')); ?>')"><?php echo esc_html($this->message('Delete','Видалити')); ?></a></td></tr><?php endforeach;?></tbody></table></div>
  <script>window.UAFInitialSchema=<?php echo wp_json_encode($initial_schema);?>;window.UAFFormId=<?php echo (int)$id;?>;window.UAFTemplateId=<?php echo (int)$template_id;?>;window.UAFTemplateEdit=<?php echo $is_template_edit?'true':'false';?>;window.UAFFormSettings=<?php echo wp_json_encode($initial_settings);?>;</script><?php
  echo ob_get_clean();
 }
 public function templates(){
  if(!current_user_can('manage_options'))return;
  $templates=get_posts(array('post_type'=>self::TEMPLATE,'post_status'=>'publish','numberposts'=>-1,'orderby'=>'title','order'=>'ASC'));
  echo '<div class="wrap uaf-admin"><h1>'.esc_html($this->message('UA Forms templates','Шаблони UA Forms')).'</h1>';
  echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ua-forms')).'">'.esc_html($this->message('Create blank form','Створити порожню форму')).'</a></p>';
  echo '<div class="uaf-template-cards">';
  foreach($templates as $template){
   $id=(int)$template->ID;
   $schema=$this->raw_schema($id);
   $fields=UAF_Schema::flatten($schema);
   $builtin=(bool)get_post_meta($id,'_uaf_builtin_key',true);
   $settings=get_post_meta($id,'_uaf_form_settings',true);
   echo '<article class="uaf-template-card"><div class="uaf-template-card-preview">';
   foreach(array_slice($fields,0,6) as $field){
    $type=$field['type']??'text';$label=$field['label']??ucfirst($type);
    if($type==='heading')echo '<strong>'.esc_html($label).'</strong>';
    elseif($type==='paragraph')echo '<small>'.esc_html(wp_trim_words($label,8)).'</small>';
    elseif($type==='divider')echo '<hr>';
    elseif($type==='pagebreak')echo '<span class="uaf-template-step">'.esc_html($this->message('Next step','Наступний крок')).'</span>';
    else echo '<span class="uaf-template-preview-field"><small>'.esc_html($label).'</small><i></i></span>';
   }
   echo '</div><div class="uaf-template-card-body"><h2>'.esc_html($template->post_title).'</h2><p>'.esc_html(count($fields).' '.$this->message('fields','полів')).' · '.esc_html($builtin?$this->message('Built-in','Вбудований'):$this->message('My template','Мій шаблон')).'</p>';
   $dependencies=UAF_Integrations::check_dependencies(array('schema'=>$schema,'settings'=>$settings));
   foreach($dependencies as $dependency)echo '<div class="notice notice-warning inline"><p>'.esc_html($dependency['message']).' <a href="'.esc_url($dependency['install_url']).'">'.esc_html($this->message('Install / connect','Встановити / підключити')).'</a></p></div>';
   echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ua-forms&use_template='.$id)).'">'.esc_html($this->message('Use template','Створити форму')).'</a>';
   if(!$builtin){
    echo ' <a class="button" href="'.esc_url(admin_url('admin.php?page=ua-forms&edit_template='.$id)).'">'.esc_html($this->message('Edit template','Редагувати')).'</a>';
    $delete=wp_nonce_url(admin_url('admin-post.php?action=uaf_delete_template&template_id='.$id),'uaf_delete_template_'.$id);
    echo ' <a class="button-link-delete" href="'.esc_url($delete).'" onclick="return confirm(\''.esc_js($this->message('Delete this template?','Видалити цей шаблон?')).'\')">'.esc_html($this->message('Delete','Видалити')).'</a>';
   }
   echo '</p></div></article>';
  }
  echo '</div></div>';
 }
 public function submissions(){
  if(!current_user_can('manage_options'))return;
  $view_id=absint($_GET['view']??0);
  if($view_id){
   $submission=get_post($view_id);
   if(!$submission||$submission->post_type!==self::SUBMISSION){echo '<div class="wrap"><h1>'.esc_html($this->message('Submission not found','Заявку не знайдено')).'</h1></div>';return;}
   $data=get_post_meta($view_id,'_uaf_data',true);$data=is_array($data)?$data:array();$files=get_post_meta($view_id,'_uaf_files',true);$files=is_array($files)?$files:array();
   echo '<div class="wrap"><h1>'.esc_html($this->message('Submission details','Перегляд заявки')).'</h1><p><a class="button" href="'.esc_url(admin_url('admin.php?page=uaf-submissions')).'">'.esc_html($this->message('Back to submissions','До списку заявок')).'</a></p>';
   echo '<p><strong>'.esc_html($this->message('Form','Форма')).':</strong> '.esc_html(get_post_meta($view_id,'_uaf_form_title',true)).' · '.esc_html(get_the_date('Y-m-d H:i',$view_id)).'</p>';
   echo '<table class="widefat striped"><thead><tr><th>'.esc_html($this->message('Field','Поле')).'</th><th>'.esc_html($this->message('Value','Значення')).'</th></tr></thead><tbody>';
   foreach($data as $label=>$value)echo '<tr><th>'.esc_html($label).'</th><td>'.nl2br(esc_html(is_array($value)?implode(', ',$value):(string)$value)).'</td></tr>';
   foreach($files as $index=>$file){
    if(is_array($file)){
     $download=wp_nonce_url(add_query_arg(array('action'=>'uaf_download_file','submission_id'=>$view_id,'file_index'=>$index),admin_url('admin-post.php')),'uaf_download_file_'.$view_id.'_'.$index);
     echo '<tr><th>'.esc_html($this->message('File','Файл')).'</th><td><a href="'.esc_url($download).'">'.esc_html($file['name']??$this->message('Download file','Завантажити файл')).'</a></td></tr>';
    }elseif(is_string($file))echo '<tr><th>'.esc_html($this->message('File','Файл')).'</th><td><a href="'.esc_url($file).'" target="_blank" rel="noopener">'.esc_html(basename($file)).'</a></td></tr>';
   }
   echo '</tbody></table></div>';return;
  }
  $page=max(1,absint($_GET['paged']??1));$form_filter=absint($_GET['form_id']??0);$search=sanitize_text_field(wp_unslash($_GET['s']??''));
  $meta_query=array();
  if($form_filter)$meta_query[]=array('key'=>'_uaf_form_id','value'=>$form_filter,'compare'=>'=');
  if($search)$meta_query[]=array('key'=>'_uaf_data','value'=>$search,'compare'=>'LIKE');
  $args=array('post_type'=>self::SUBMISSION,'post_status'=>'private','posts_per_page'=>20,'paged'=>$page,'orderby'=>'date','order'=>'DESC');
  if($meta_query)$args['meta_query']=$meta_query;
  $query=new WP_Query($args);
  $forms=get_posts(array('post_type'=>self::FORM,'post_status'=>'publish','numberposts'=>-1));
  echo '<div class="wrap"><h1>'.esc_html($this->message('Form submissions','Заявки з форм')).'</h1>';
  echo '<form method="get" class="uaf-submission-filters"><input type="hidden" name="page" value="uaf-submissions"><input type="search" name="s" value="'.esc_attr($search).'" placeholder="'.esc_attr($this->message('Search submission values','Пошук у заявках')).'"><select name="form_id"><option value="0">'.esc_html($this->message('All forms','Усі форми')).'</option>';
  foreach($forms as $form)echo '<option value="'.(int)$form->ID.'" '.selected($form_filter,(int)$form->ID,false).'>'.esc_html($form->post_title).'</option>';
  echo '</select><button class="button">'.esc_html($this->message('Filter','Фільтрувати')).'</button></form>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('uaf_bulk_delete_submissions');echo '<input type="hidden" name="action" value="uaf_bulk_delete_submissions"><div class="tablenav top"><button class="button" onclick="return confirm(\''.esc_js($this->message('Delete selected submissions?','Видалити вибрані заявки?')).'\')">'.esc_html($this->message('Delete selected','Видалити вибрані')).'</button> ';
  $export_url=wp_nonce_url(add_query_arg(array('action'=>'uaf_export_submissions','form_id'=>$form_filter,'s'=>$search),admin_url('admin-post.php')),'uaf_export_submissions');
  echo '<a class="button" href="'.esc_url($export_url).'">'.esc_html($this->message('Export CSV','Експорт CSV')).'</a></div>';
  echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" onclick="jQuery(\'.uaf-submission-check\').prop(\'checked\',this.checked)"></td><th>'.esc_html($this->message('Date','Дата')).'</th><th>'.esc_html($this->message('Form','Форма')).'</th><th>'.esc_html($this->message('Name / Email','Ім’я / Email')).'</th><th>'.esc_html($this->message('Actions','Дії')).'</th></tr></thead><tbody>';
  if($query->have_posts()){
   foreach($query->posts as $item){
    $data=get_post_meta($item->ID,'_uaf_data',true);$data=is_array($data)?$data:array();$name='';$email='';
    foreach($data as $label=>$value){if(stripos($label,'name')!==false||strpos($label,'Ім')!==false||strpos($label,'ім')!==false)$name=is_scalar($value)?(string)$value:'';if(stripos($label,'email')!==false||stripos($label,'e-mail')!==false)$email=is_scalar($value)?(string)$value:'';}
    $detail=admin_url('admin.php?page=uaf-submissions&view='.$item->ID);
    echo '<tr><th class="check-column"><input class="uaf-submission-check" type="checkbox" name="submission_ids[]" value="'.(int)$item->ID.'"></th><td>'.esc_html(get_the_date('Y-m-d H:i',$item)).'</td><td>'.esc_html(get_post_meta($item->ID,'_uaf_form_title',true)).'</td><td>'.esc_html(trim($name.' '.$email)).'</td><td><a href="'.esc_url($detail).'">'.esc_html($this->message('View','Переглянути')).'</a></td></tr>';
   }
  }else echo '<tr><td colspan="5">'.esc_html($this->message('No submissions found.','Заявок не знайдено.')).'</td></tr>';
  echo '</tbody></table></form>';
  $pages=(int)$query->max_num_pages;
  if($pages>1)echo '<div class="tablenav"><div class="tablenav-pages">'.wp_kses_post(paginate_links(array('base'=>add_query_arg('paged','%#%'),'format'=>'','current'=>$page,'total'=>$pages))).'</div></div>';
  echo '</div>';wp_reset_postdata();
 }
 public function bulk_delete_submissions(){
  if(!current_user_can('manage_options'))wp_die('Forbidden');
  check_admin_referer('uaf_bulk_delete_submissions');
  foreach((array)($_POST['submission_ids']??array()) as $id){$id=absint($id);$post=get_post($id);if($post&&$post->post_type===self::SUBMISSION){UAF_Mailer::delete_submission_files($id);wp_delete_post($id,true);}}
  wp_safe_redirect(admin_url('admin.php?page=uaf-submissions&deleted=1'));exit;
 }
 public function export_submissions(){
  if(!current_user_can('manage_options'))wp_die('Forbidden');
  check_admin_referer('uaf_export_submissions');
  $form_filter=absint($_GET['form_id']??0);$search=sanitize_text_field(wp_unslash($_GET['s']??''));
  $meta_query=array();if($form_filter)$meta_query[]=array('key'=>'_uaf_form_id','value'=>$form_filter,'compare'=>'=');if($search)$meta_query[]=array('key'=>'_uaf_data','value'=>$search,'compare'=>'LIKE');
  $args=array('post_type'=>self::SUBMISSION,'post_status'=>'private','posts_per_page'=>-1,'orderby'=>'date','order'=>'DESC');if($meta_query)$args['meta_query']=$meta_query;
  $items=get_posts($args);$columns=array('Date','Form');$rows=array();
  foreach($items as $item){$data=get_post_meta($item->ID,'_uaf_data',true);$data=is_array($data)?$data:array();$columns=array_unique(array_merge($columns,array_keys($data)));$rows[]=array($item,$data);}
  nocache_headers();header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename=ua-forms-submissions-'.gmdate('Y-m-d').'.csv');
  $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,$columns);
  foreach($rows as $row){$line=array();foreach($columns as $column){if($column==='Date')$line[]=get_the_date('Y-m-d H:i',$row[0]);elseif($column==='Form')$line[]=get_post_meta($row[0]->ID,'_uaf_form_title',true);else{$value=$row[1][$column]??'';$line[]=is_array($value)?implode(', ',$value):(string)$value;}}fputcsv($out,$line);}
  fclose($out);exit;
 }
 public function subscribers(){
  if(!current_user_can('manage_options'))return;
  global $wpdb;
  $table=$wpdb->prefix.'uaf_subscribers';
  $page=max(1,absint($_GET['paged']??1));$per_page=20;$offset=($page-1)*$per_page;
  $status=sanitize_key($_GET['status']??'');$form_id=absint($_GET['form_id']??0);$search=sanitize_email(wp_unslash($_GET['s']??''));
  $where='WHERE 1=1';$params=array();
  if(in_array($status,array('pending','active','unsubscribed'),true)){$where.=' AND status=%s';$params[]=$status;}
  if($form_id){$where.=' AND form_id=%d';$params[]=$form_id;}
  if($search!==''){$where.=' AND email LIKE %s';$params[]='%'.$wpdb->esc_like($search).'%';}
  $count_sql="SELECT COUNT(*) FROM {$table} {$where}";
  $total=(int)($params?$wpdb->get_var($wpdb->prepare($count_sql,$params)):$wpdb->get_var($count_sql));
  $list_sql="SELECT * FROM {$table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";
  $list_params=array_merge($params,array($per_page,$offset));
  $items=$wpdb->get_results($wpdb->prepare($list_sql,$list_params));
  $forms=get_posts(array('post_type'=>self::FORM,'post_status'=>'publish','numberposts'=>-1));
  echo '<div class="wrap"><h1>'.esc_html($this->message('Email subscribers','Підписники')).'</h1>';
  echo '<form method="get" class="uaf-submission-filters"><input type="hidden" name="page" value="uaf-subscribers"><input type="search" name="s" value="'.esc_attr($search).'" placeholder="'.esc_attr($this->message('Search email','Пошук email')).'"><select name="form_id"><option value="0">'.esc_html($this->message('All forms','Усі форми')).'</option>';
  foreach($forms as $form)echo '<option value="'.(int)$form->ID.'" '.selected($form_id,(int)$form->ID,false).'>'.esc_html($form->post_title).'</option>';
  echo '</select><select name="status"><option value="">'.esc_html($this->message('All statuses','Усі статуси')).'</option>';
  foreach(array('pending'=>$this->message('Pending','Очікує підтвердження'),'active'=>$this->message('Active','Активний'),'unsubscribed'=>$this->message('Unsubscribed','Відписаний')) as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($status,$key,false).'>'.esc_html($label).'</option>';
  echo '</select><button class="button">'.esc_html($this->message('Filter','Фільтрувати')).'</button></form>';
  echo '<table class="widefat striped"><thead><tr><th>Email</th><th>'.esc_html($this->message('Form','Форма')).'</th><th>'.esc_html($this->message('Source','Джерело')).'</th><th>'.esc_html($this->message('Categories','Категорії')).'</th><th>'.esc_html($this->message('Status','Статус')).'</th><th>'.esc_html($this->message('Created','Створено')).'</th></tr></thead><tbody>';
  if($items){
   foreach($items as $item){
    $term_ids=json_decode((string)$item->term_ids,true);$category_label=$this->message('All categories','Усі категорії');
    if(is_array($term_ids)&&$term_ids){$term_objects=get_terms(array('taxonomy'=>$item->taxonomy,'include'=>array_map('absint',$term_ids),'hide_empty'=>false));if(!is_wp_error($term_objects)&&$term_objects)$category_label=implode(', ',wp_list_pluck($term_objects,'name'));}
    $status_label=array('pending'=>$this->message('Pending','Очікує підтвердження'),'active'=>$this->message('Active','Активний'),'unsubscribed'=>$this->message('Unsubscribed','Відписаний'))[$item->status]??$item->status;
    echo '<tr><td>'.esc_html($item->email).'</td><td>'.esc_html(get_the_title((int)$item->form_id)).'</td><td>'.esc_html($item->post_type).'</td><td>'.esc_html($category_label).'</td><td>'.esc_html($status_label).'</td><td>'.esc_html($item->created_at).'</td></tr>';
   }
  }else echo '<tr><td colspan="6">'.esc_html($this->message('No subscribers found.','Підписників не знайдено.')).'</td></tr>';
  echo '</tbody></table>';
  $pages=(int)ceil($total/$per_page);
  if($pages>1)echo '<div class="tablenav"><div class="tablenav-pages">'.wp_kses_post(paginate_links(array('base'=>add_query_arg('paged','%#%'),'format'=>'','current'=>$page,'total'=>$pages))).'</div></div>';
  echo '</div>';
 }
 public function settings(){
  if(!current_user_can('manage_options'))return;
  $s=$this->settings_data();
  $projects=UAF_Integrations::get_projects();
  ob_start();?>
  <div class="wrap uaf-admin"><h1><?php echo esc_html($this->message('UA Forms — Settings','UA Forms — Налаштування')); ?></h1>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>">
   <?php wp_nonce_field('uaf_settings'); ?><input type="hidden" name="action" value="uaf_settings">
   <h2><?php echo esc_html($this->message('Email delivery','Надсилання email')); ?></h2>
   <table class="form-table"><tr><th><label for="uaf-default-email"><?php echo esc_html($this->message('Default recipient email','Email отримувача за замовчуванням')); ?></label></th><td>
   <input id="uaf-default-email" class="regular-text" type="email" name="email" value="<?php echo esc_attr($s['email']); ?>" required>
   <p class="description"><?php echo esc_html($this->message('Used when a form has no individual recipient email.','Використовується, якщо для конкретної форми не задано окремий email.')); ?></p>
   </td></tr></table>
   <h2><?php echo esc_html($this->message('UA Project Manager connection','Підключення до UA Project Manager')); ?></h2>
   <fieldset><label><input type="radio" name="uapm_mode" value="auto" <?php checked($s['uapm_mode'],'auto'); ?>> <?php echo esc_html($this->message('Auto / local','Авто / локально')); ?></label><br>
   <label><input type="radio" name="uapm_mode" value="local" <?php checked($s['uapm_mode'],'local'); ?>> <?php echo esc_html($this->message('Local UA Project Manager','UA Project Manager на цьому сайті')); ?></label><br>
   <label><input type="radio" name="uapm_mode" value="remote" <?php checked($s['uapm_mode'],'remote'); ?>> <?php echo esc_html($this->message('External site (REST API)','Зовнішній сайт (REST API)')); ?></label></fieldset>
   <table class="form-table"><tr><th><label for="uaf-hub-url"><?php echo esc_html($this->message('Hub URL','Адреса хабу')); ?></label></th><td><input id="uaf-hub-url" class="regular-text" type="url" name="uapm_hub_url" value="<?php echo esc_attr($s['uapm_hub_url']); ?>" placeholder="https://uaserver.pp.ua"><p class="description">GET /wp-json/uapm/v1/projects</p></td></tr></table>
   <p><button class="button button-primary"><?php echo esc_html($this->message('Save settings','Зберегти налаштування')); ?></button></p>
  </form>
  <?php if(class_exists('UAF_GitHub_Updater')): ?><hr><h2><?php echo esc_html($this->message('Plugin updates','Оновлення плагіна')); ?></h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('uaf_check_updates'); ?><input type="hidden" name="action" value="uaf_check_updates"><button class="button"><?php echo esc_html($this->message('Check for updates','Перевірити оновлення')); ?></button></form><?php if(isset($_GET['uaf_update_check'])): ?><p><?php echo esc_html($_GET['uaf_update_check']==='checked'?$this->message('GitHub release manifest checked.','Маніфест релізу GitHub перевірено.'):($this->message('Could not check for updates.','Не вдалося перевірити оновлення.'))); ?></p><?php endif; ?><?php endif; ?>
    <hr><h2><?php echo esc_html($this->message('Project list status','Стан списку проєктів')); ?></h2>
  <?php if(is_wp_error($projects)): ?><div class="notice notice-warning inline"><p><?php echo esc_html($projects->get_error_message()); ?></p></div><?php else: ?><p><?php echo esc_html(sprintf($this->message('%d active projects loaded.','Завантажено активних проєктів: %d.'),count($projects))); ?></p><?php endif; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('uaf_refresh_projects'); ?><input type="hidden" name="action" value="uaf_refresh_projects"><button class="button"><?php echo esc_html($this->message('Refresh project list','Оновити список проєктів')); ?></button></form>
  </div><?php
  echo ob_get_clean();
 }
 public function save_settings(){
  if(!current_user_can('manage_options'))wp_die('Forbidden');
  check_admin_referer('uaf_settings');
  $email=sanitize_email(wp_unslash($_POST['email']??get_option('admin_email')));
  if(!is_email($email))$email=get_option('admin_email');
  $mode=sanitize_key(wp_unslash($_POST['uapm_mode']??'auto'));
  if(!in_array($mode,array('auto','local','remote'),true))$mode='auto';
  $hub=esc_url_raw(wp_unslash($_POST['uapm_hub_url']??'https://uaserver.pp.ua'));
  if(!$hub||!wp_http_validate_url($hub))$hub='https://uaserver.pp.ua';
  update_option(self::OPT,array('email'=>$email,'uapm_mode'=>$mode,'uapm_hub_url'=>untrailingslashit($hub)),false);
  delete_transient(UAF_Integrations::PROJECTS_CACHE);
  wp_safe_redirect(admin_url('admin.php?page=uaf-settings&updated=1'));exit;
 }
 public function check_updates(){
  if(!current_user_can('manage_options'))wp_die('Forbidden');
  check_admin_referer('uaf_check_updates');
  if(!class_exists('UAF_GitHub_Updater')){wp_safe_redirect(admin_url('admin.php?page=uaf-settings&uaf_update_check=unavailable'));exit;}
  $manifest=UAF_GitHub_Updater::instance()->check_now();
  $status=!empty($manifest['version'])?'checked':'failed';
  wp_safe_redirect(add_query_arg('uaf_update_check',$status,admin_url('admin.php?page=uaf-settings')));exit;
 }
 public function refresh_projects(){
  if(!current_user_can('manage_options'))wp_die('Forbidden');
  check_admin_referer('uaf_refresh_projects');
  $result=UAF_Integrations::refresh_projects();
  $status=is_wp_error($result)?'error':'refreshed';
  wp_safe_redirect(add_query_arg('uaf_projects',$status,admin_url('admin.php?page=uaf-settings')));exit;
 }
 private function get_price(){
  $service=$this->paybox_service();
  if(!$service||!class_exists('UAPM\PayBox\UPB_Freemius'))return false;
  $price=\UAPM\PayBox\UPB_Freemius::service_pricing($service);
  return !empty($price['usd_price'])?$price:false;
 }
 private function format_price($p){
  $out='$'.number_format_i18n((float)$p['usd_price'],2);
  if(!empty($p['uah_price']))$out.=' (≈ '.number_format_i18n((float)$p['uah_price'],0).' грн)';
  return $out.' / one-time';
 }
 private function upgrade_url(){
  $service=$this->paybox_service();
  if($service&&class_exists('UAPM\PayBox\UPB_Freemius'))return \UAPM\PayBox\UPB_Freemius::checkout_url($service);
  return 'https://uaserver.pp.ua/';
 }
 private function privat_checkout_url(){
  $service=$this->paybox_service();
  if(is_array($service)){
   if(!empty($service['privat_konvert_enabled'])&&!empty($service['privat_konvert_url']))return esc_url_raw($service['privat_konvert_url']);
   if(!empty($service['privat_enabled'])&&!empty($service['privat_url']))return esc_url_raw($service['privat_url']);
  }
  if(is_object($service)){
   if(!empty($service->privat_konvert_enabled)&&!empty($service->privat_konvert_url))return esc_url_raw($service->privat_konvert_url);
   if(!empty($service->privat_enabled)&&!empty($service->privat_url))return esc_url_raw($service->privat_url);
  }
  return '';
 }
 public function refresh_price(){
  if(!current_user_can('manage_options'))wp_die('Forbidden');
  check_admin_referer('uaf_refresh_price');
  $sid=$this->paybox_service_id();
  if($sid&&class_exists('UAPM\PayBox\UPB_Services')){
   $all=\UAPM\PayBox\UPB_Services::all();
   if(isset($all[$sid])){unset($all[$sid]['freemius_price_cache']);\UAPM\PayBox\UPB_Services::save($sid,$all[$sid]);}
  }
  $this->get_price();
  wp_safe_redirect(admin_url('admin.php?page=uaf-settings'));exit;
 }
 public function uapm_access_changed($project_id,$target,$type,$active,$payment_id){ /* Pro access is verified by UA Pay Box's signed Freemius license records. */ }
}

add_action('plugins_loaded',function(){UAF_Subscriptions::boot();UA_Forms::instance();});
register_activation_hook(__FILE__,array('UAF_Subscriptions','install'));



/* UA Tools shared admin footer and UA Project Manager advertising integration. */
if (!class_exists('UA_Tools_Admin_Promo', false)) {
    final class UA_Tools_Admin_Promo {
        private static $items = array();

        public static function boot($slug, $title) {
            $slug = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$slug));
            if (!$slug || isset(self::$items[$slug])) return;
            self::$items[$slug] = array('title' => trim(strip_tags((string)$title)));
            add_action('admin_menu', function() use ($slug, $title) {
                add_options_page(
                    $title . ' — ' . (strpos((string)get_locale(), 'uk') === 0 ? 'Реклама' : 'Promotion'),
                    $title . ' — ' . (strpos((string)get_locale(), 'uk') === 0 ? 'Реклама' : 'Promotion'),
                    'manage_options',
                    'ua-tools-promo-' . $slug,
                    function() use ($slug) { UA_Tools_Admin_Promo::settings_page($slug); }
                );
            }, 99);
            add_action('admin_enqueue_scripts', function($hook) use ($slug) {
                if (strpos((string)$hook, 'ua-tools-promo-' . $slug) === false) return;
                wp_enqueue_media();
                wp_add_inline_script('jquery', "jQuery(function($){var frame;$('#uatp-select-{$slug}').on('click',function(e){e.preventDefault();frame=wp.media({title:'Select banner',button:{text:'Use banner'},multiple:false,library:{type:'image'}});frame.on('select',function(){var a=frame.state().get('selection').first().toJSON();$('#uatp-image-id-{$slug}').val(a.id);$('#uatp-preview-{$slug}').attr('src',a.url).show();});frame.open();});$('#uatp-clear-{$slug}').on('click',function(e){e.preventDefault();$('#uatp-image-id-{$slug}').val('');$('#uatp-preview-{$slug}').hide();});});");
            });
            add_action('admin_footer', function() use ($slug) { UA_Tools_Admin_Promo::render_footer($slug); }, 99);
        }

        private static function option_key($slug) { return 'ua_tools_admin_promo_' . preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$slug)); }

        public static function settings_page($slug) {
            if (!current_user_can('manage_options')) wp_die('Access denied');
            $o = get_option(self::option_key($slug), array());
            $o = wp_parse_args(is_array($o) ? $o : array(), array(
                'enabled' => 0, 'html' => '', 'url' => '', 'image_id' => 0, 'project_id' => 0
            ));
            $uk = strpos((string)get_locale(), 'uk') === 0;
            $save_url = admin_url('options.php');
            echo '<div class="wrap"><h1>' . esc_html(self::$items[$slug]['title']) . ' — ' . esc_html($uk ? 'Блок «Всі плагіни» та реклама' : 'All plugins and advertising') . '</h1>';
            echo '<form method="post" action="' . esc_url($save_url) . '">';
            settings_fields('ua_tools_admin_promo_group_' . $slug);
            echo '<input type="hidden" name="' . esc_attr(self::option_key($slug)) . '[enabled]" value="0">';
            echo '<p><label><input type="checkbox" name="' . esc_attr(self::option_key($slug)) . '[enabled]" value="1" ' . checked(!empty($o['enabled']), true, false) . '> ' . esc_html($uk ? 'Показувати блок унизу адмінки' : 'Show the block at the bottom of the admin area') . '</label></p>';
            echo '<h2>' . esc_html($uk ? 'Рекламний блок' : 'Advertising block') . '</h2>';
            echo '<p>' . esc_html($uk ? 'Вкажіть HTML або виберіть банер із медіатеки. Посилання застосовується до банера.' : 'Enter HTML or select a banner from the media library. The URL is used for the banner.') . '</p>';
            echo '<p><label>' . esc_html($uk ? 'HTML-код реклами' : 'Advertisement HTML') . '</label><textarea class="large-text code" rows="6" name="' . esc_attr(self::option_key($slug)) . '[html]">' . esc_textarea($o['html']) . '</textarea></p>';
            echo '<p><label>' . esc_html($uk ? 'URL переходу' : 'Target URL') . '</label><input class="regular-text" type="url" name="' . esc_attr(self::option_key($slug)) . '[url]" value="' . esc_attr($o['url']) . '" placeholder="https://"></p>';
            $image = $o['image_id'] ? wp_get_attachment_image_url((int)$o['image_id'], 'large') : '';
            echo '<input type="hidden" id="uatp-image-id-' . esc_attr($slug) . '" name="' . esc_attr(self::option_key($slug)) . '[image_id]" value="' . absint($o['image_id']) . '">';
            echo '<p><button class="button" id="uatp-select-' . esc_attr($slug) . '">' . esc_html($uk ? 'Вибрати банер із медіатеки' : 'Choose banner from media library') . '</button> <button class="button" id="uatp-clear-' . esc_attr($slug) . '">' . esc_html($uk ? 'Очистити' : 'Clear') . '</button></p>';
            echo '<img id="uatp-preview-' . esc_attr($slug) . '" src="' . esc_url($image ?: '') . '" style="max-width:360px;height:auto;' . ($image ? '' : 'display:none;') . '">';
            echo '<h2>' . esc_html($uk ? 'Зв’язок з UA Project Manager' : 'UA Project Manager connection') . '</h2>';
            echo '<p>' . esc_html($uk ? 'ID проєкту з рекламним блоком у UA Project Manager. Якщо активний блок знайдено, він має пріоритет над локальним банером.' : 'Project ID with an advertising block in UA Project Manager. An active linked block takes priority over the local banner.') . '</p>';
            $projects = class_exists('UAPM_Projects') ? UAPM_Projects::get_all(array('limit' => 200, 'orderby' => 'name', 'order' => 'ASC')) : array();
            if (is_array($projects) && !empty($projects)) {
                echo '<select name="' . esc_attr(self::option_key($slug)) . '[project_id]"><option value="0">' . esc_html($uk ? '— Не вибрано —' : '— Not selected —') . '</option>';
                foreach ($projects as $project) {
                    $pid = absint($project->id ?? 0);
                    if (!$pid) continue;
                    echo '<option value="' . $pid . '" ' . selected(absint($o['project_id']), $pid, false) . '>' . esc_html($project->name ?? ('Project #' . $pid)) . '</option>';
                }
                echo '</select>';
            } else {
                echo '<input type="number" min="0" name="' . esc_attr(self::option_key($slug)) . '[project_id]" value="' . absint($o['project_id']) . '">';
            }
            submit_button($uk ? 'Зберегти' : 'Save');
            echo '</form></div>';
        }

        public static function register_settings() {
            foreach (self::$items as $slug => $item) {
                register_setting('ua_tools_admin_promo_group_' . $slug, self::option_key($slug), array(
                    'type' => 'array',
                    'sanitize_callback' => function($value) {
                        $value = is_array($value) ? $value : array();
                        return array(
                            'enabled' => !empty($value['enabled']) ? 1 : 0,
                            'html' => current_user_can('unfiltered_html') ? (string)($value['html'] ?? '') : wp_kses_post((string)($value['html'] ?? '')),
                            'url' => esc_url_raw($value['url'] ?? ''),
                            'image_id' => absint($value['image_id'] ?? 0),
                            'project_id' => absint($value['project_id'] ?? 0),
                        );
                    },
                    'default' => array()
                ));
            }
        }

        private static function project_ad($project_id) {
            global $wpdb;
            if (!$project_id) return null;
            $table = $wpdb->prefix . 'uapm_ad_blocks';
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists !== $table) return null;
            $today = current_time('Y-m-d');
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT banner_html,banner_image,target_url,project_ids FROM {$table} WHERE status='active' AND start_date<=%s AND end_date>=%s ORDER BY id DESC LIMIT 50",
                $today, $today
            ), ARRAY_A);
            foreach ((array)$rows as $row) {
                $ids = json_decode((string)$row['project_ids'], true);
                if (is_array($ids) && in_array((int)$project_id, array_map('intval', $ids), true)) return $row;
            }
            return null;
        }

        public static function render_footer($slug) {
            if (!current_user_can('manage_options')) return;
            $o = get_option(self::option_key($slug), array());
            if (empty($o['enabled'])) return;
            $ad = self::project_ad(absint($o['project_id'] ?? 0));
            $html = '';
            if ($ad) {
                if (!empty($ad['banner_html'])) {
                    $html = wp_kses_post($ad['banner_html']);
                    if (!empty($ad['target_url']) && stripos($html, '<a ') === false) $html = '<a href="' . esc_url($ad['target_url']) . '" target="_blank" rel="noopener noreferrer">' . $html . '</a>';
                } elseif (!empty($ad['banner_image'])) $html = '<a href="' . esc_url($ad['target_url']) . '" target="_blank" rel="noopener noreferrer"><img src="' . esc_url($ad['banner_image']) . '" alt="" style="max-width:100%;height:auto"></a>';
            }
            if (!$html && !empty($o['html'])) {
                $html = current_user_can('unfiltered_html') ? $o['html'] : wp_kses_post($o['html']);
                if (!empty($o['url']) && stripos($html, '<a ') === false) $html = '<a href="' . esc_url($o['url']) . '" target="_blank" rel="noopener noreferrer">' . $html . '</a>';
            }
            if (!$html && !empty($o['image_id'])) {
                $src = wp_get_attachment_image_url((int)$o['image_id'], 'large');
                if ($src) { $img = '<img src="' . esc_url($src) . '" alt="" style="max-width:100%;height:auto">'; $html = !empty($o['url']) ? '<a href="' . esc_url($o['url']) . '" target="_blank" rel="noopener noreferrer">' . $img . '</a>' : $img; }
            }
            $uk = strpos((string)get_locale(), 'uk') === 0;
            echo '<div class="ua-tools-admin-promo" style="box-sizing:border-box;margin:24px 20px 12px 0;padding:14px 18px;background:#fff;border:1px solid #dcdcde;border-radius:8px;display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap">';
            echo '<a href="https://uaserver.pp.ua" target="_blank" rel="noopener noreferrer" style="font-weight:700;text-decoration:none">' . esc_html($uk ? 'Всі плагіни' : 'All plugins') . '</a>';
            if ($html) echo '<div style="flex:1;min-width:240px;text-align:center">' . $html . '</div>';
            echo '</div>';
        }
    }
    add_action('admin_init', array('UA_Tools_Admin_Promo', 'register_settings'), 20);
}

if (class_exists('UA_Tools_Admin_Promo')) { UA_Tools_Admin_Promo::boot('ua-forms', 'UA Forms'); }

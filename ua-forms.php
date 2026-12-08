<?php
/**
 * Plugin Name: UA Forms
 * Plugin URI: https://uaserver.pp.ua/
 * Description: Visual form builder, reusable templates, secure submissions and Pro features.
 * Version: 1.1.4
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
define('UAF_VERSION','1.1.4');
define('UAF_FILE',__FILE__);
define('UAF_PATH',plugin_dir_path(__FILE__));
define('UAF_URL',plugin_dir_url(__FILE__));

require_once UAF_PATH . 'includes/class-uaf-i18n.php';
require_once UAF_PATH . 'includes/class-uaf-integrations.php';
require_once UAF_PATH . 'includes/class-uaf-schema.php';
require_once UAF_PATH . 'includes/class-uaf-templates.php';
require_once UAF_PATH . 'includes/class-uaf-mailer.php';

final class UA_Forms {
 const FORM='uaf_form'; const TEMPLATE='uaf_template'; const SUBSCRIBER='uaf_subscriber'; const OPT='uaf_settings';
 private static $instance;
 public static function instance(){return self::$instance?:self::$instance=new self();}
 private function __construct(){
  add_action('init',[$this,'types']);
  add_action('init',[$this,'handle_subscription_action'],20);
  add_action('transition_post_status',[$this,'queue_new_post_notifications'],10,3);
  add_action('uaf_send_digest',[$this,'send_subscription_batch']);
  add_action('init',[$this,'seed_default_templates'],40);
  add_action('init',[$this,'register_block']);
  add_action('widgets_init',[$this,'register_widget']);
  add_action('init',[$this,'register_paybox_service'],30);
  add_action('admin_menu',[$this,'menu']);
  add_action('admin_enqueue_scripts',[$this,'admin_assets']);
  add_action('wp_enqueue_scripts',[$this,'front_register']);
  add_shortcode('ua_form',[$this,'shortcode']);
  add_action('wp_ajax_uaf_save',[$this,'save_form']);
  add_action('wp_ajax_uaf_template_save',[$this,'save_template']);
  add_action('wp_ajax_uaf_template_load',[$this,'load_template']);
  add_action('wp_ajax_uaf_subscription_terms',[$this,'subscription_terms']);
  add_action('wp_ajax_uaf_submit',[$this,'submit']); add_action('wp_ajax_nopriv_uaf_submit',[$this,'submit']);
  add_action('admin_post_uaf_settings',[$this,'save_settings']);
  add_action('admin_post_uaf_refresh_projects',[$this,'refresh_projects']);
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
 public function register_block(){
  if(!function_exists('register_block_type'))return;
  wp_register_script('uaf-block',UAF_URL.'assets/block.js',['wp-blocks','wp-element','wp-components','wp-i18n'],UAF_VERSION,true);
  $items=[];foreach($this->forms() as $form)$items[]=['value'=>(int)$form->ID,'label'=>$form->post_title];
  wp_localize_script('uaf-block','UAFBlock',['forms'=>$items,'language'=>strpos(strtolower(get_locale()),'uk')===0?'uk':'en']);
  register_block_type('ua-forms/form',['editor_script'=>'uaf-block','attributes'=>['formId'=>['type'=>'integer','default'=>0]],'render_callback'=>[$this,'render_block']]);
 }
 public function render_block($attributes){$id=absint($attributes['formId']??0);return $id?do_shortcode('[ua_form id="'.$id.'"]'):'';}
 public function register_widget(){if(class_exists('WP_Widget'))register_widget('UA_Forms_Widget');}
 public function action_links($links){$label=strpos(strtolower(get_locale()),'uk')===0?'Створити форми':'Build forms';array_unshift($links,'<a href="'.esc_url(admin_url('admin.php?page=ua-forms')).'">'.esc_html($label).'</a>');return $links;}
 public function admin_assets($hook){
  if(strpos($hook,'ua-forms')===false&&strpos($hook,'uaf-')===false)return;
  wp_enqueue_media();
  wp_enqueue_style('uaf-admin',UAF_URL.'assets/admin.css',[],UAF_VERSION);
  wp_enqueue_script('uaf-admin',UAF_URL.'assets/admin.js',['jquery','jquery-ui-sortable','jquery-ui-draggable','jquery-ui-droppable','jquery-ui-resizable'],UAF_VERSION,true);
  wp_localize_script('uaf-admin','UAFAdmin',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('uaf_admin'),'isPro'=>$this->is_pro(),'language'=>strpos(strtolower(get_locale()),'uk')===0?'uk':'en','strings'=>['saved'=>'Saved','failed'=>'Could not save'],'previewUrl'=>admin_url('admin.php?page=ua-forms')]);
 }
 public function front_register(){
  wp_register_style('uaf-front',UAF_URL.'assets/front.css',[],UAF_VERSION);
  wp_register_script('uaf-front',UAF_URL.'assets/front.js',[],UAF_VERSION,true);
  wp_localize_script('uaf-front','UAFFront',['ajax'=>admin_url('admin-ajax.php'),'language'=>strpos(strtolower(get_locale()),'uk')===0?'uk':'en']);
 }

 private function message($en,$uk){return uaf_t($uk,$en);}
 private function translate_output($html){
  if(strpos(strtolower(get_locale()),'uk')!==0)return $html;
  $map=[
   'Free activation hostname does not match this installation.'=>'Адреса Free-активації не відповідає цій інсталяції.',
   'This local check does not centrally register separate WordPress installations.'=>'Ця локальна перевірка не реєструє окремі інсталяції WordPress у центральній системі.',
   'Upgrade to Pro'=>'Перейти на PRO','Pay via Privat Konvert'=>'Оплатити через Приват Конверт',
   'Form name'=>'Назва форми','New form'=>'Нова форма','Save form'=>'Зберегти форму','Save as template'=>'Зберегти як шаблон',
   'Fields'=>'Поля','Drag fields to the canvas.'=>'Перетягніть поля на робочу область.','Text area'=>'Багаторядковий текст',
   'Rich text'=>'Форматований текст','Website'=>'Вебсайт','Radio'=>'Перемикачі','Dropdown'=>'Випадаючий список',
   'File upload'=>'Завантаження файлу','Image upload'=>'Завантаження зображення','Image block'=>'Блок зображення',
   'Text block'=>'Текстовий блок','Calculator (Pro)'=>'Калькулятор (PRO)','New page (Pro)'=>'Нова сторінка (PRO)',
   'Saved templates'=>'Збережені шаблони','Choose template…'=>'Оберіть шаблон…','Load template'=>'Завантажити шаблон',
   'Field properties'=>'Властивості поля','Select a field to edit it.'=>'Оберіть поле для редагування.',
   'Form layout'=>'Макет форми','Columns'=>'Колонки','Embed'=>'Вставлення','Save the form first'=>'Спочатку збережіть форму',
   'Forms'=>'Форми','Name'=>'Назва','Shortcode'=>'Шорткод','Edit'=>'Редагувати','Delete'=>'Видалити',
   'Delete this form?'=>'Видалити цю форму?','Templates'=>'Шаблони','Submissions'=>'Заявки','Settings'=>'Налаштування',
   'UA Forms templates'=>'Шаблони UA Forms','Save a configured form as a reusable template from the builder. Templates are stored on this website.'=>'Збережіть налаштовану форму як шаблон у конструкторі. Шаблони зберігаються на цьому сайті.',
   'Open builder'=>'Відкрити конструктор','Form submissions'=>'Отримані заявки','Date'=>'Дата','Details'=>'Деталі',
   'UA Forms — Settings'=>'UA Forms — Налаштування','Email delivery'=>'Надсилання email','Notification email'=>'Email для сповіщень',
   'Uses WordPress wp_mail(). No additional form plugin or mail API is required. Actual delivery depends on your hosting mail service.'=>'Використовується WordPress wp_mail(). Доставка листів залежить від поштового сервісу вашого хостингу.',
   'UA Project Manager / Freemius'=>'UA Project Manager / Freemius',
   'Оплата, ціна, Product ID, Plan ID та ключі Freemius налаштовуються централізовано в'=>'Оплата, ціна, Product ID, Plan ID та ключі Freemius налаштовуються централізовано в',
   'Save settings'=>'Зберегти налаштування','Plan and upgrade'=>'Тариф і оновлення','UA Forms Pro active'=>'UA Forms PRO активовано',
   'UA Forms Free'=>'UA Forms Free','Price:'=>'Ціна:','Not synced — configure the UA Forms service in UA Project Manager → Pay Box → Services.'=>'Не синхронізовано — налаштуйте UA Forms у UA Project Manager → Pay Box → Послуги.',
   'Refresh price'=>'Оновити ціну','Upgrade to Pro'=>'Перейти на PRO',
   'Security check:'=>'Перевірка безпеки:','Company'=>'Компанія','Send'=>'Надіслати','Choose…'=>'Оберіть…',
   'Open Viber'=>'Відкрити Viber','Open Telegram'=>'Відкрити Telegram',
   'Your name'=>'Ваше ім’я','Message'=>'Повідомлення','Phone number'=>'Номер телефону',
   'Preferred call time'=>'Зручний час для дзвінка','Morning'=>'Вранці','Afternoon'=>'Вдень','Evening'=>'Увечері',
   'What do you need?'=>'Що вас цікавить?','Service'=>'Послуга','Product'=>'Товар','Other'=>'Інше',
   'Request details'=>'Деталі запиту','Full name'=>'Повне ім’я','Phone'=>'Телефон',
   'I agree to the terms'=>'Підтверджую згоду з умовами','I agree'=>'Погоджуюсь',
   'Rate our service'=>'Оцініть нашу роботу','Your feedback'=>'Ваш відгук',
   'Attendance date'=>'Дата участі','Number of attendees'=>'Кількість учасників',
   'Thank you! Your message has been sent.'=>'Дякуємо! Ваше повідомлення надіслано.',
   'Security check failed. Please try again.'=>'Перевірку безпеки не пройдено. Спробуйте ще раз.',
   'Please wait and try again.'=>'Зачекайте та спробуйте ще раз.',
   'Too many requests. Try again later.'=>'Забагато запитів. Спробуйте пізніше.',
   'Invalid form.'=>'Некоректна форма.','Mail could not be sent by this server.'=>'Сервер не зміг надіслати листа.',
   'Required: '=>'Обов’язкове поле: ','Invalid email: '=>'Некоректна email-адреса: ',
   'File exceeds 5 MB or upload failed.'=>'Файл перевищує 5 МБ або сталася помилка завантаження.',
   'File type not allowed.'=>'Цей тип файлу заборонено.','Only JPG, PNG and WebP images are allowed.'=>'Дозволені лише зображення JPG, PNG та WebP.',
   'Required file: '=>'Потрібно додати файл: ','File upload failed.'=>'Не вдалося завантажити файл.',
   'Pro access required.'=>'Потрібен доступ PRO.','Email subscription'=>'Підписка на email-розсилку','Subscribe to new posts'=>'Підписка на нові записи','Build forms'=>'Створити форми','Form'=>'Форма','Select form'=>'Оберіть форму','Select a form'=>'Оберіть форму','Answer to security question'=>'Відповідь на запитання безпеки','Field key:'=>'Ключ поля:','Use {field_key} in formulas, for example {f_price}*{f_quantity}.'=>'Використовуйте {field_key} у формулах, наприклад {f_price}*{f_quantity}.','Choose from Media Library'=>'Вибрати з медіатеки','Image'=>'Зображення','Formula'=>'Формула','Minimum'=>'Мінімум','Maximum'=>'Максимум','Step'=>'Крок','Save settings'=>'Зберегти налаштування','one-time'=>'одноразово','Free: visual form builder, reusable templates, email notifications, contact fields and spam protection. Free target policy: one production website plus localhost. Central activation across separate WordPress installations is not connected yet; the current hostname lock is local to this installation.'=>'Free: візуальний конструктор форм, шаблони, email-сповіщення, контактні поля та захист від спаму. Умови Free: один робочий сайт і localhost. Централізована активація між окремими інсталяціями WordPress ще не підключена; зараз обмеження домену перевіряється локально.', 'Pro: unlimited websites, calculator fields and multi-page forms.'=>'PRO: необмежена кількість сайтів, поля-калькулятори та багатосторінкові форми.', 'Display a UA Forms form.'=>'Відображення форми UA Forms.','Display a form created with UA Forms.'=>'Відображення форми, створеної за допомогою UA Forms.','Select form'=>'Оберіть форму','Select a form'=>'Оберіть форму','Resize field'=>'Змінити розмір поля','Field label'=>'Назва поля','Placeholder'=>'Підказка','Help text'=>'Допоміжний текст','Width (%)'=>'Ширина (%)','Height (px)'=>'Висота (px)','Required'=>'Обов’язкове','Options (one per line)'=>'Варіанти (по одному в рядку)','Saving…'=>'Збереження…','Saved'=>'Збережено','Save failed'=>'Не вдалося зберегти','Template name:'=>'Назва шаблону:','Template saved.'=>'Шаблон збережено.','Could not save template.'=>'Не вдалося зберегти шаблон.','Could not load template.'=>'Не вдалося завантажити шаблон.','Text'=>'Текст','Shortcode'=>'Шорткод','Radio buttons'=>'Перемикачі','Checkboxes'=>'Прапорці','Number'=>'Число','Date'=>'Дата','Heading'=>'Заголовок','Divider'=>'Розділювач','Section title; no visitor input.'=>'Заголовок розділу; не збирає відповіді.','Horizontal separator; no visitor input.'=>'Горизонтальний розділювач; не збирає відповіді.','Email confirmation and notifications about new posts.'=>'Підтвердження email та сповіщення про нові записи.','Add this field to your form.'=>'Додати це поле до форми.',' fields'=>' полів','Preview'=>'Попередній перегляд','Back to builder'=>'Повернутися до конструктора','Templates'=>'Шаблони','Click a field or drag it to the form. The ? icon explains each field.'=>'Натисніть на поле або перетягніть його у форму. Значок ? пояснює призначення поля.','Load selected template'=>'Завантажити вибраний шаблон','Email subscription'=>'Підписка на email-розсилку','Phone mask'=>'Маска телефону','Use 9 for each digit. Other characters are shown as entered.'=>'Використовуйте 9 для кожної цифри. Інші символи маски відображаються без змін.','Required field'=>'Обов’язкове поле','Field label / text'=>'Назва поля / текст','Internal field key:'=>'Внутрішній ключ поля:','Section heading'=>'Заголовок розділу','Add your explanatory text here.'=>'Додайте тут пояснювальний текст.','A section title. It is not an input and visitors do not submit a value.'=>'Заголовок розділу. Це не поле введення, відвідувач нічого не вводить.','A horizontal line that visually separates form sections.'=>'Горизонтальна лінія для візуального поділу частин форми.','A special email-only form. Visitors confirm their address, then receive an email when a new post is published.'=>'Спеціальна форма лише для email. Відвідувач підтверджує адресу, після чого отримує листи про нові опубліковані записи.','A one-line text input for a name or short answer.'=>'Однорядкове поле для імені або короткої відповіді.','A larger field for a message or detailed answer.'=>'Велике поле для повідомлення або розгорнутої відповіді.','A date picker.'=>'Вибір дати з календаря.','Choose exactly one option.'=>'Можна вибрати лише один варіант.','Choose one or more options.'=>'Можна вибрати один або декілька варіантів.','A phone number with a Viber contact link.'=>'Номер телефону з посиланням для відкриття Viber.','A phone number with a Telegram contact link.'=>'Номер телефону з посиланням для відкриття Telegram.'
  ];
  return strtr($html,$map);
 }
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
   \UAPM\PayBox\upb_register_service('ua-forms','UA Forms',['description'=>'UA Forms Pro — unlimited websites, calculator fields and multi-page forms.','enabled'=>1]);
   return function_exists('UAPM\PayBox\upb_get_service')?\UAPM\PayBox\upb_get_service('ua-forms'):null;
  }
  return null;
 }
 private function paybox_service_id(){return function_exists('UAPM\PayBox\upb_service_id')?(int)\UAPM\PayBox\upb_service_id('ua-forms'):0;}
 private function is_pro(){
  $sid=$this->paybox_service_id();
  if(!$sid||!function_exists('UAPM\\PayBox\\upb_check_user_premium'))return false;
  $current=get_current_user_id();
  if($current&&user_can($current,'manage_options')){
   $active=(bool)\UAPM\PayBox\upb_check_user_premium($current,$sid);
   if($active)update_option('uaf_pro_user_id',$current,false);
   elseif((int)get_option('uaf_pro_user_id',0)===$current)delete_option('uaf_pro_user_id');
  }
  $owner=absint(get_option('uaf_pro_user_id',0));
  return $owner>0&&(bool)\UAPM\PayBox\upb_check_user_premium($owner,$sid);
 }
 public function builder(){
  if(!current_user_can('manage_options'))return;
  $id=absint($_GET['form']??0);$post=$id?get_post($id):null;$schema=$id?$this->schema($id):[];
  if(!empty($_GET['uaf_preview'])&&$post&&$post->post_type===self::FORM){$this->front_register();echo '<div class="wrap"><h1>'.esc_html($post->post_title).' — '.esc_html($this->message('Preview','Попередній перегляд')).'</h1><p><a class="button" href="'.esc_url(admin_url('admin.php?page=ua-forms&form='.$id)).'">'.esc_html($this->message('Back to builder','Повернутися до конструктора')).'</a></p>';echo do_shortcode('[ua_form id="'.$id.'"]');echo '</div>';return;}
  ob_start();
  $templates=get_posts(['post_type'=>self::TEMPLATE,'numberposts'=>-1,'post_status'=>'publish']);
  ?>
  <div class="wrap uaf-admin"><h1>UA Forms <small>v<?php echo esc_html(UAF_VERSION); ?></small></h1>
  <?php if($id): foreach(UAF_Integrations::check_dependencies(array('schema'=>$this->raw_schema($id),'settings'=>get_post_meta($id,'_uaf_form_settings',true))) as $dependency): ?><div class="notice notice-warning"><p><?php echo esc_html($dependency['message']); ?> <a href="<?php echo esc_url($dependency['install_url']); ?>"><?php echo esc_html($this->message('Install / connect','Встановити / підключити')); ?></a> · <a href="<?php echo esc_url($dependency['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($this->message('Details','Детальніше')); ?></a></p></div><?php endforeach; endif; ?>
  <div class="uaf-toolbar"><label>Form name <input id="uaf-title" value="<?php echo esc_attr($post?$post->post_title:'New form'); ?>"></label><button class="button button-primary" id="uaf-save">Save form</button><button class="button" id="uaf-preview">Preview</button><button class="button" id="uaf-save-template">Save as template</button><span id="uaf-status" role="status"></span></div>
  <div class="uaf-builder"><aside class="uaf-panel"><h2>Fields</h2><p>Click a field or drag it to the form. The ? icon explains each field.</p><div id="uaf-palette">
  <?php foreach(['text'=>'Text','textarea'=>'Text area','email'=>'Email','phone'=>'Phone','number'=>'Number','url'=>'Website','project_select'=>'Project','radio'=>'Radio buttons','checkbox'=>'Checkboxes','select'=>'Dropdown','date'=>'Date','file'=>'File upload','image'=>'Image upload','editor'=>'Rich text','image_display'=>'Image block','viber'=>'Viber','telegram'=>'Telegram','heading'=>'Heading','paragraph'=>'Text block','divider'=>'Divider','calculator'=>'Calculator (Pro)','pagebreak'=>'New page (Pro)','subscription'=>'Email subscription'] as $k=>$v):?><button class="uaf-palette-item" data-type="<?php echo esc_attr($k); ?>" type="button"><span><?php echo esc_html($v); ?></span><span class="uaf-palette-help" title="<?php echo esc_attr($k==='heading'?'Section title; no visitor input.':($k==='divider'?'Horizontal separator; no visitor input.':($k==='subscription'?'Email confirmation and notifications about new posts.':'Add this field to your form.'))); ?>" aria-label="Help">?</span><?php if(in_array($k,['calculator','pagebreak'],true))echo ' <em>PRO</em>';?></button><?php endforeach;?>
  </div><h3>Templates</h3><div class="uaf-template-gallery"><?php foreach($templates as $t):$ts=$this->schema($t->ID);?><button type="button" class="uaf-template-preview" data-title="<?php echo esc_attr($t->post_title);?>" data-schema="<?php echo esc_attr(wp_json_encode($ts));?>" data-settings="<?php echo esc_attr(wp_json_encode(UAF_Mailer::sanitize_settings(get_post_meta($t->ID,'_uaf_form_settings',true))));?>"><span class="uaf-template-thumb"><?php foreach(array_slice($ts,0,5) as $tf):$ft=$tf['type']??'text';if($ft==='heading'):?><b class="uaf-thumb-heading"><?php echo esc_html($tf['label']??'Heading');?></b><?php elseif($ft==='paragraph'):?><small class="uaf-thumb-paragraph"><?php echo esc_html(wp_trim_words($tf['label']??'Text',5));?></small><?php elseif($ft==='divider'):?><hr class="uaf-thumb-divider"><?php else:?><span class="uaf-thumb-field"><small><?php echo esc_html($tf['label']??ucfirst($ft));?></small><i class="uaf-thumb-control"></i></span><?php endif;endforeach;?></span><strong><?php echo esc_html($t->post_title);?></strong><small><?php echo esc_html(count($ts).' fields');?></small></button><?php endforeach;?></div></aside>
  <main class="uaf-panel"><div class="uaf-canvas-head"><b>Form layout</b><label>Columns <select id="uaf-columns"><?php for($i=1;$i<=4;$i++):?><option value="<?php echo $i;?>" <?php selected((int)get_post_meta($id,'_uaf_columns',true)?:2,$i);?>><?php echo $i;?></option><?php endfor;?></select></label></div><div id="uaf-fields" class="uaf-fields"></div></main>
  <aside class="uaf-panel"><h2>Field properties</h2><div id="uaf-properties"><p>Select a field to edit it.</p></div><hr><h2>Form settings</h2><div id="uaf-form-settings"></div><hr><p><b>Embed</b></p><code id="uaf-shortcode"><?php echo $id?'[ua_form id="'.$id.'"]':'Save the form first';?></code></aside></div>
  <h2>Forms</h2><table class="widefat striped"><thead><tr><th>Name</th><th>Shortcode</th><th></th></tr></thead><tbody id="uaf-forms-list"><?php foreach($this->forms() as $f):?><tr data-form-id="<?php echo (int)$f->ID;?>"><td class="uaf-list-name"><?php echo esc_html($f->post_title);?></td><td><code class="uaf-list-shortcode">[ua_form id="<?php echo (int)$f->ID;?>"]</code></td><td><a class="uaf-list-edit" href="<?php echo esc_url(admin_url('admin.php?page=ua-forms&form='.$f->ID));?>">Edit</a> | <a href="<?php echo esc_url(get_delete_post_link($f->ID));?>" onclick="return confirm('Delete this form?')">Delete</a></td></tr><?php endforeach;?></tbody></table></div>
  <script>window.UAFInitial=<?php echo wp_json_encode($schema);?>;window.UAFFormId=<?php echo (int)$id;?>;window.UAFFormSettings=<?php echo wp_json_encode(UAF_Mailer::get_form_settings($id));?>;</script><?php
  echo $this->translate_output(ob_get_clean());
 }
 private function clean_schema($items){
  $allowed=['subscription','text','textarea','editor','email','phone','number','url','project_select','radio','checkbox','select','date','file','image','image_display','viber','telegram','heading','paragraph','divider','calculator','pagebreak'];$out=[];
  foreach(array_slice((array)$items,0,100) as $f){if(!is_array($f))continue;$type=sanitize_key($f['type']??'text');if(!in_array($type,$allowed,true))continue;
   $out[]=['key'=>sanitize_key($f['key']??wp_generate_password(9,false)),'type'=>$type,'label'=>sanitize_text_field($f['label']??ucfirst($type)),'required'=>!empty($f['required']),'placeholder'=>sanitize_text_field($f['placeholder']??''),'help'=>sanitize_text_field($f['help']??''),'width'=>min(100,max(10,absint($f['width']??100))),'height'=>min(800,max(30,absint($f['height']??100))),'options'=>array_map('sanitize_text_field',(array)($f['options']??[])),'default'=>sanitize_text_field($f['default']??''),'min'=>floatval($f['min']??0),'max'=>floatval($f['max']??100000),'step'=>max(0.01,floatval($f['step']??1)),'formula'=>sanitize_text_field($f['formula']??''),'image_url'=>esc_url_raw($f['image_url']??''),'mask'=>sanitize_text_field($f['mask']??'+38 (999) 999-99-99')];
  }
  return $out;
 }
 public function save_form(){
  check_ajax_referer('uaf_admin','nonce');if(!current_user_can('manage_options'))wp_send_json_error(['message'=>'Forbidden'],403);
  $id=absint($_POST['id']??0);$title=sanitize_text_field(wp_unslash($_POST['title']??'New form'));$schema=$this->clean_schema(json_decode(wp_unslash($_POST['schema']??'[]'),true));
  $data=['post_type'=>self::FORM,'post_status'=>'publish','post_title'=>$title];if($id){$data['ID']=$id;$id=wp_update_post($data,true);}else $id=wp_insert_post($data,true);
  if(is_wp_error($id))wp_send_json_error(['message'=>$id->get_error_message()]);update_post_meta($id,'_uaf_schema',$schema);update_post_meta($id,'_uaf_columns',min(4,max(1,absint($_POST['columns']??2))));$form_settings=json_decode(wp_unslash($_POST['settings']??'[]'),true);if(is_array($form_settings))update_post_meta($id,'_uaf_form_settings',UAF_Mailer::sanitize_settings($form_settings));wp_send_json_success(['id'=>$id,'shortcode'=>'[ua_form id="'.$id.'"]']);
 }
 public function save_template(){
  check_ajax_referer('uaf_admin','nonce');if(!current_user_can('manage_options'))wp_send_json_error();
  $title=sanitize_text_field(wp_unslash($_POST['title']??'My template'));$schema=$this->clean_schema(json_decode(wp_unslash($_POST['schema']??'[]'),true));$id=wp_insert_post(['post_type'=>self::TEMPLATE,'post_status'=>'publish','post_title'=>$title],true);
  if(is_wp_error($id))wp_send_json_error();update_post_meta($id,'_uaf_schema',$schema);$form_settings=json_decode(wp_unslash($_POST['settings']??'[]'),true);if(is_array($form_settings))update_post_meta($id,'_uaf_form_settings',UAF_Mailer::sanitize_settings($form_settings));wp_send_json_success(['id'=>$id]);
 }
 public function load_template(){
  check_ajax_referer('uaf_admin','nonce');if(!current_user_can('manage_options'))wp_send_json_error(['message'=>'Forbidden'],403);
  $id=absint($_POST['id']??0);$p=get_post($id);if(!$p||$p->post_type!==self::TEMPLATE)wp_send_json_error(['message'=>'Template not found'],404);
  wp_send_json_success(['schema'=>$this->schema($id),'settings'=>UAF_Mailer::sanitize_settings(get_post_meta($id,'_uaf_form_settings',true))]);
 }
 public function subscription_terms(){
  check_ajax_referer('uaf_admin','nonce');
  if(!current_user_can('manage_options'))wp_send_json_error(array('message'=>'Forbidden'),403);
  $post_type=sanitize_key(wp_unslash($_POST['post_type']??'post'));
  $taxonomies=array('post'=>'category','product'=>'product_cat','hp_listing'=>'hp_listing_category');
  if(!isset($taxonomies[$post_type]))wp_send_json_error(array('message'=>'Invalid source'),400);
  $taxonomy=$taxonomies[$post_type];
  if(!taxonomy_exists($taxonomy))wp_send_json_success(array('taxonomy'=>$taxonomy,'terms'=>array()));
  $terms=get_terms(array('taxonomy'=>$taxonomy,'hide_empty'=>false,'number'=>200,'orderby'=>'name','order'=>'ASC'));
  if(is_wp_error($terms))wp_send_json_error(array('message'=>$terms->get_error_message()),500);
  $items=array();foreach($terms as $term)$items[]=array('id'=>(int)$term->term_id,'name'=>$term->name);
  wp_send_json_success(array('taxonomy'=>$taxonomy,'terms'=>$items));
 }
 public function templates(){if(!current_user_can('manage_options'))return;ob_start();echo '<div class="wrap"><h1>UA Forms templates</h1><p>Save a configured form as a reusable template from the builder. Templates are stored on this website.</p><p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ua-forms')).'">Open builder</a></p><ul>';foreach(get_posts(['post_type'=>self::TEMPLATE,'numberposts'=>-1]) as $t)echo '<li>'.esc_html($t->post_title).'</li>';echo '</ul></div>';echo $this->translate_output(ob_get_clean());}
 public function submissions(){if(!current_user_can('manage_options'))return;ob_start();$items=get_posts(['post_type'=>'uaf_submission','numberposts'=>50,'post_status'=>'private']);echo '<div class="wrap"><h1>Form submissions</h1><table class="widefat striped"><thead><tr><th>Date</th><th>Form</th><th>Details</th></tr></thead><tbody>';foreach($items as $p)echo '<tr><td>'.esc_html($p->post_date).'</td><td>'.esc_html(get_post_meta($p->ID,'_uaf_form_title',true)).'</td><td><pre>'.esc_html(get_post_meta($p->ID,'_uaf_data',true)).'</pre></td></tr>';echo '</tbody></table></div>';echo $this->translate_output(ob_get_clean());}
 public function shortcode($atts){
  $a=shortcode_atts(['id'=>0],$atts);$id=absint($a['id']);$p=get_post($id);if(!$p||$p->post_type!==self::FORM)return '';$schema=$this->schema($id);if(!$schema)return '';
  $dependencies=UAF_Integrations::check_dependencies(array('schema'=>$this->raw_schema($id),'settings'=>get_post_meta($id,'_uaf_form_settings',true)));
  if($dependencies){
   if(!current_user_can('manage_options'))return '';
   $notice='<div class="uaf-dependency-notices">';
   foreach($dependencies as $dependency)$notice.='<div class="notice notice-warning"><p>'.esc_html($dependency['message']).' <a href="'.esc_url($dependency['install_url']).'">'.esc_html($this->message('Install / connect','Встановити / підключити')).'</a> · <a href="'.esc_url($dependency['url']).'" target="_blank" rel="noopener">'.esc_html($this->message('Details','Детальніше')).'</a></p></div>';
   return $notice.'</div>';
  }
  wp_enqueue_style('uaf-front');wp_enqueue_script('uaf-front');if(array_filter($schema,function($f){return isset($f['type'])&&$f['type']==='editor';}))wp_enqueue_editor();$cols=min(4,max(1,absint(get_post_meta($id,'_uaf_columns',true)?:1)));
  $captcha_a=wp_rand(1,9);$captcha_b=wp_rand(1,9);$captcha_payload=$captcha_a.':'.$captcha_b;$captcha_token=base64_encode($captcha_payload.'|'.hash_hmac('sha256',$captcha_payload,wp_salt('auth')));
  $is_subscription=(bool)array_filter($schema,function($field){return ($field['type']??'')==='subscription';});
  $form_settings=UAF_Mailer::get_form_settings($id);$submit_label=$form_settings['submit_label']?:($is_subscription?$this->message('Subscribe','Підписатися'):$this->message('Send','Надіслати'));
  ob_start();?><form class="uaf-form" data-form="<?php echo $id;?>" enctype="multipart/form-data"><?php if(isset($_GET['uaf_subscription'])){$notice=sanitize_key(wp_unslash($_GET['uaf_subscription']));if($notice==='confirmed')echo '<p class="uaf-subscription-notice" role="status">'.esc_html($this->message('Your subscription is confirmed.','Підписку підтверджено.')).'</p>';elseif($notice==='unsubscribed')echo '<p class="uaf-subscription-notice" role="status">'.esc_html($this->message('You have been unsubscribed.','Ви відписалися від розсилки.')).'</p>';}?><div class="uaf-form-grid" style="--uaf-cols:<?php echo $cols;?>"><?php foreach($schema as $f)$this->front_field($f);?></div><div class="uaf-honeypot" aria-hidden="true"><label>Company<input name="uaf_company" tabindex="-1" autocomplete="off"></label></div><input type="hidden" name="form_id" value="<?php echo $id;?>"><input type="hidden" name="uaf_nonce" value="<?php echo esc_attr(wp_create_nonce('uaf_submit'));?>"><input type="hidden" name="uaf_started" value="<?php echo time();?>"><div class="uaf-captcha"><label>Security check: <?php echo (int)$captcha_a;?> + <?php echo (int)$captcha_b;?> = <input type="number" name="uaf_captcha_answer" required inputmode="numeric" aria-label="Answer to security question"></label><input type="hidden" name="uaf_captcha_token" value="<?php echo esc_attr($captcha_token);?>"></div><button class="uaf-submit" type="submit"><?php echo esc_html($submit_label);?></button><div class="uaf-feedback" aria-live="polite"></div></form><?php return $this->translate_output(ob_get_clean());
 }
 private function front_field($f){
  $t=$f['type'];$k=sanitize_key($f['key']);$n='uaf_fields['.$k.']';$req=!empty($f['required'])?'required':'';$w=(int)$f['width'];$h=(int)$f['height'];
  if($t==='pagebreak'){echo '<div class="uaf-page-break" data-page-break="1"></div>';return;}
  if($t==='image_display'){if(empty($f['image_url']))return;echo '<div class="uaf-item uaf-image-block" style="--uaf-width:'.$w.'%;--uaf-height:'.$h.'px"><img src="'.esc_url($f['image_url']).'" alt="'.esc_attr($f['label']).'" style="width:100%;height:'.$h.'px;object-fit:contain"></div>';return;}
  if(in_array($t,['heading','paragraph','divider'],true)){echo '<div class="uaf-item uaf-static" style="--uaf-width:'.$w.'%">'.($t==='heading'?'<h3>'.esc_html($f['label']).'</h3>':($t==='paragraph'?'<p>'.esc_html($f['label']).'</p>':'<hr>')).'</div>';return;}
  echo '<div class="uaf-item" style="--uaf-width:'.$w.'%;--uaf-height:'.$h.'px"><label>'.esc_html($f['label']).(!empty($f['required'])?' <span>*</span>':'').'</label>';
  $ph=esc_attr($f['placeholder']);$val=esc_attr($f['default']);
  if($t==='editor'){wp_editor($f['default'],'uaf_editor_'.$k,['textarea_name'=>$n,'textarea_rows'=>6,'media_buttons'=>false,'teeny'=>true,'quicktags'=>true,'tinymce'=>true]);}elseif($t==='subscription')echo '<input type="email" name="'.esc_attr($n).'" value="'.$val.'" placeholder="'.($ph?:esc_attr($this->message('Your email address','Ваша електронна адреса'))).'" autocomplete="email" '.$req.'>';
  elseif($t==='project_select'){
   $projects=UAF_Integrations::get_projects();
   if(is_wp_error($projects)){
    if(current_user_can('manage_options'))echo '<p class="uaf-dependency-warning">'.esc_html($projects->get_error_message()).' <a href="'.esc_url(admin_url('admin.php?page=uaf-settings')).'">'.esc_html($this->message('Open settings','Відкрити налаштування')).'</a></p>';
   }else{
    echo '<select name="'.esc_attr($n).'" '.$req.'><option value="">'.esc_html($this->message('Choose a project…','Оберіть проєкт…')).'</option>';
    foreach($projects as $project)echo '<option value="'.(int)$project['id'].'">'.esc_html($project['name']).'</option>';
    echo '</select>';
   }
  }
  elseif($t==='textarea')echo '<textarea name="'.esc_attr($n).'" placeholder="'.$ph.'" '.$req.'>'.esc_textarea($f['default']).'</textarea>';
  elseif(in_array($t,['radio','checkbox'],true)){foreach($f['options'] as $o)echo '<label class="uaf-choice"><input type="'.($t==='radio'?'radio':'checkbox').'" name="'.esc_attr($n).($t==='checkbox'?'[]':'').'" value="'.esc_attr($o).'" '.$req.'> '.esc_html($o).'</label>';}
  elseif($t==='select'){echo '<select name="'.esc_attr($n).'" '.$req.'><option value="">Choose…</option>';foreach($f['options'] as $o)echo '<option value="'.esc_attr($o).'">'.esc_html($o).'</option>';echo '</select>';}
  elseif(in_array($t,['file','image'],true))echo '<input type="file" name="'.esc_attr($n).'" '.($t==='image'?'accept="image/jpeg,image/png,image/webp"':'').' '.$req.'>';
  elseif($t==='calculator'&&$this->is_pro())echo '<input type="number" name="'.esc_attr($n).'" data-uaf-calculator="'.esc_attr($f['formula']).'" min="'.esc_attr($f['min']).'" max="'.esc_attr($f['max']).'" step="'.esc_attr($f['step']).'" '.$req.' readonly>';
  else{$type=in_array($t,['email','number','date','url'],true)?$t:'text';echo '<input type="'.esc_attr(in_array($t,['phone','viber','telegram'],true)?'tel':$type).'" name="'.esc_attr($n).'" value="'.$val.'" placeholder="'.$ph.'" '.(in_array($t,['phone','viber','telegram'],true)?'data-uaf-phone="1" data-uaf-phone-mask="'.esc_attr($f['mask']??'+38 (999) 999-99-99').'" inputmode="tel"':'').' '.$req.'>';}
  if($f['help'])echo '<small>'.esc_html($f['help']).'</small>';if(in_array($t,['viber','telegram'],true))echo '<a class="uaf-contact-link" data-contact="'.esc_attr($t).'" href="#">Open '.esc_html(ucfirst($t)).'</a>';echo '</div>';
 }
 private function calculate_formula($formula,$input){
  $formula=preg_replace_callback('/\\{([a-zA-Z0-9_-]+)\\}/',function($m)use($input){$v=$input[$m[1]]??0;if(is_array($v)||!is_numeric($v))return '0';return (string)(float)$v;},(string)$formula);
  $expr=preg_replace('/\\s+/','',$formula);
  if($expr===''||strlen($expr)>500)return false;
  preg_match_all('/(?:\\d+(?:\\.\\d+)?|\\.\\d+|[()+\\-*\\/])/',$expr,$matches);
  $tokens=$matches[0];
  if(implode('',$tokens)!==$expr)return false;
  $i=0;$parseExpression=null;$parseTerm=null;$parseFactor=null;
  $parseFactor=function()use(&$parseExpression,&$parseFactor,&$i,$tokens){
   if(!isset($tokens[$i]))return false;$token=$tokens[$i++];
   if($token==='('){$value=$parseExpression();if(($tokens[$i]??'')!==')')return false;$i++;return $value;}
   if($token==='-'){$value=$parseFactor();return $value===false?false:-$value;}
   if($token==='+')return $parseFactor();
   return is_numeric($token)?(float)$token:false;
  };
  $parseTerm=function()use(&$parseFactor,&$i,$tokens){
   $value=$parseFactor();if($value===false)return false;
   while(isset($tokens[$i])&&in_array($tokens[$i],array('*','/'),true)){
    $op=$tokens[$i++];$next=$parseFactor();if($next===false||($op==='/'&&0.0===(float)$next))return false;
    $value=$op==='*'?$value*$next:$value/$next;
   }return $value;
  };
  $parseExpression=function()use(&$parseTerm,&$i,$tokens){
   $value=$parseTerm();if($value===false)return false;
   while(isset($tokens[$i])&&in_array($tokens[$i],array('+','-'),true)){
    $op=$tokens[$i++];$next=$parseTerm();if($next===false)return false;$value=$op==='+'?$value+$next:$value-$next;
   }return $value;
  };
  $result=$parseExpression();
  return $result!==false&&$i===count($tokens)&&is_finite($result)?$result:false;
 }
 public function handle_subscription_action(){
  $confirm=sanitize_text_field(wp_unslash($_GET['uaf_confirm']??''));$unsubscribe=sanitize_text_field(wp_unslash($_GET['uaf_unsubscribe']??''));$id=absint($_GET['uaf_subscriber']??0);
  if(!$id||(!$confirm&&!$unsubscribe))return;$subscriber=get_post($id);if(!$subscriber||$subscriber->post_type!==self::SUBSCRIBER)return;
  if($confirm){$stored=(string)get_post_meta($id,'_uaf_confirm_hash',true);if($stored&&hash_equals($stored,hash('sha256',$confirm))){update_post_meta($id,'_uaf_sub_status','active');delete_post_meta($id,'_uaf_confirm_hash');update_post_meta($id,'_uaf_confirmed_at',current_time('mysql'));$status='confirmed';}else{$status='invalid';}}
  else{$expected=hash_hmac('sha256','uaf_unsubscribe_'.$id,wp_salt('auth'));if($unsubscribe&&hash_equals($expected,$unsubscribe)){update_post_meta($id,'_uaf_sub_status','unsubscribed');$status='unsubscribed';}else{$status='invalid';}}
  $return_url=wp_validate_redirect((string)get_post_meta($id,'_uaf_return_url',true),home_url('/'));$url=remove_query_arg(['uaf_confirm','uaf_unsubscribe','uaf_subscriber','uaf_subscription'],$return_url);wp_safe_redirect(add_query_arg('uaf_subscription',$status,$url));exit;
 }
 private function subscribe_email($email){
  $email=sanitize_email($email);if(!is_email($email))return new WP_Error('invalid_email',$this->message('Please enter a valid email address.','Вкажіть коректну email-адресу.'));
  $existing=get_posts(['post_type'=>self::SUBSCRIBER,'post_status'=>'private','numberposts'=>1,'meta_key'=>'_uaf_sub_email','meta_value'=>$email]);$id=$existing?(int)$existing[0]->ID:0;
  if($id&&get_post_meta($id,'_uaf_sub_status',true)==='active')return true;
  if(!$id){$id=wp_insert_post(['post_type'=>self::SUBSCRIBER,'post_status'=>'private','post_title'=>$email],true);if(is_wp_error($id))return $id;}
  update_post_meta($id,'_uaf_sub_email',$email);update_post_meta($id,'_uaf_sub_status','pending');$return_url=wp_get_referer();if($return_url)update_post_meta($id,'_uaf_return_url',wp_validate_redirect($return_url,home_url('/')));
  $confirm=wp_generate_password(48,false,false);
  update_post_meta($id,'_uaf_confirm_hash',hash('sha256',$confirm));
  $confirm_url=add_query_arg(['uaf_confirm'=>$confirm,'uaf_subscriber'=>$id],home_url('/'));
  $body=$this->message('Please confirm your subscription by opening this link:','Підтвердіть підписку, перейшовши за посиланням:')."\n".$confirm_url."\n\n".$this->message('If you did not request this, ignore this email.','Якщо ви не залишали запит, просто проігноруйте цей лист.');
  if(!wp_mail($email,$this->message('Confirm your subscription','Підтвердіть підписку'),$body,['Content-Type: text/plain; charset=UTF-8']))return new WP_Error('mail_failed',$this->message('The confirmation email could not be sent. Please try again later.','Не вдалося надіслати лист підтвердження. Спробуйте пізніше.'));
  return 'pending';
 }
 public function queue_new_post_notifications($new_status,$old_status,$post){
  if($new_status!=='publish'||$old_status==='publish'||!($post instanceof WP_Post)||$post->post_type!=='post'||wp_is_post_revision($post->ID)||wp_is_post_autosave($post->ID))return;
  $queue=get_option('uaf_subscription_queue',[]);if(!is_array($queue))$queue=[];if(!in_array((int)$post->ID,$queue,true)){$queue[]=(int)$post->ID;update_option('uaf_subscription_queue',$queue,false);}
  if(!wp_next_scheduled('uaf_send_digest'))wp_schedule_single_event(time()+10,'uaf_send_digest');
 }
 public function send_subscription_batch(){
  $queue=get_option('uaf_subscription_queue',[]);if(!is_array($queue)||!$queue)return;$post_id=absint($queue[0]);$post=get_post($post_id);
  if(!$post||$post->post_status!=='publish'){array_shift($queue);update_option('uaf_subscription_queue',$queue,false);delete_option('uaf_subscription_offset');if($queue)wp_schedule_single_event(time()+10,'uaf_send_digest');return;}
  $offset=(int)get_option('uaf_subscription_offset',0);$subscribers=get_posts(['post_type'=>self::SUBSCRIBER,'post_status'=>'private','numberposts'=>50,'offset'=>$offset,'orderby'=>'ID','order'=>'ASC','meta_key'=>'_uaf_sub_status','meta_value'=>'active']);
  if(!$subscribers){array_shift($queue);update_option('uaf_subscription_queue',$queue,false);delete_option('uaf_subscription_offset');if($queue)wp_schedule_single_event(time()+10,'uaf_send_digest');return;}
  $title=get_the_title($post);$excerpt=wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_excerpt?:$post->post_content)),45,'…');
  $body=$title."\n\n".$excerpt."\n\n".$this->message('Read more:','Читати далі:')."\n".get_permalink($post);
  $mail_failed=false;foreach($subscribers as $subscriber){if(get_post_meta($subscriber->ID,'_uaf_sub_status',true)!=='active'||(int)get_post_meta($subscriber->ID,'_uaf_last_sent_post',true)===$post_id)continue;$email=sanitize_email(get_post_meta($subscriber->ID,'_uaf_sub_email',true));if(!is_email($email))continue;
   $token=hash_hmac('sha256','uaf_unsubscribe_'.$subscriber->ID,wp_salt('auth'));$url=add_query_arg(['uaf_unsubscribe'=>$token,'uaf_subscriber'=>$subscriber->ID],home_url('/'));
   $mail_body=$body."\n\n".$this->message('Unsubscribe:','Відписатися:')."\n".$url;
   if(wp_mail($email,$title,$mail_body,['Content-Type: text/plain; charset=UTF-8']))update_post_meta($subscriber->ID,'_uaf_last_sent_post',$post_id);else $mail_failed=true;
  }
  if($mail_failed){wp_schedule_single_event(time()+60,'uaf_send_digest');return;}
  update_option('uaf_subscription_offset',$offset+count($subscribers),false);wp_schedule_single_event(time()+15,'uaf_send_digest');
 }
 public function subscribers(){
  if(!current_user_can('manage_options'))return;ob_start();$items=get_posts(['post_type'=>self::SUBSCRIBER,'post_status'=>'private','numberposts'=>200,'orderby'=>'date','order'=>'DESC']);
  echo '<div class="wrap"><h1>'.esc_html($this->message('Email subscribers','Підписники email-розсилки')).'</h1><p>'.esc_html($this->message('Only confirmed addresses receive new-post notifications.','Сповіщення про нові записи отримують лише підтверджені адреси.')).'</p><table class="widefat striped"><thead><tr><th>Email</th><th>'.esc_html($this->message('Status','Статус')).'</th><th>'.esc_html($this->message('Date','Дата')).'</th></tr></thead><tbody>';
  foreach($items as $item){$status=get_post_meta($item->ID,'_uaf_sub_status',true);$label=$status==='active'?$this->message('Confirmed','Підтверджено'):($status==='pending'?$this->message('Awaiting confirmation','Очікує підтвердження'):$this->message('Unsubscribed','Відписаний'));echo '<tr><td>'.esc_html(get_post_meta($item->ID,'_uaf_sub_email',true)).'</td><td>'.esc_html($label).'</td><td>'.esc_html($item->post_date).'</td></tr>';}
  echo '</tbody></table></div>';echo $this->translate_output(ob_get_clean());
 }
 public function submit(){
  check_ajax_referer('uaf_submit','uaf_nonce');
  $captcha=base64_decode(sanitize_text_field(wp_unslash($_POST['uaf_captcha_token']??'')),true);$parts=$captcha?explode('|',$captcha,2):array();$nums=isset($parts[0])?explode(':',$parts[0],2):array();$answer=absint($_POST['uaf_captcha_answer']??-1);if(count($parts)!==2||count($nums)!==2||!hash_equals(hash_hmac('sha256',$parts[0],wp_salt('auth')),$parts[1])||$answer!==((int)$nums[0]+(int)$nums[1]))wp_send_json_error(['message'=>$this->message('Security check failed. Please try again.','Перевірку безпеки не пройдено. Спробуйте ще раз.')]);
  $id=absint($_POST['form_id']??0);$form=get_post($id);$schema=$this->schema($id);if(!$form||$form->post_type!==self::FORM||$form->post_status!=='publish'||!$schema)wp_send_json_error(['message'=>$this->message('Invalid form.','Некоректна форма.')]);
  if(!empty($_POST['uaf_company']))wp_send_json_error(['message'=>$this->message('Spam blocked.','Надсилання заблоковано як спам.')]);
  $started=absint($_POST['uaf_started']??0);if(!$started||time()-$started<3)wp_send_json_error(['message'=>$this->message('Please wait and try again.','Зачекайте та спробуйте ще раз.')]);
  $ip=$_SERVER['REMOTE_ADDR']??'unknown';$rk='uaf_rl_'.md5($ip.'|'.$id);$hits=(int)get_transient($rk);if($hits>=5)wp_send_json_error(['message'=>$this->message('Too many requests. Try again later.','Забагато запитів. Спробуйте пізніше.')]);set_transient($rk,$hits+1,HOUR_IN_SECONDS);
  $input=(array)wp_unslash($_POST['uaf_fields']??[]);$data=[];$files=[];$attachments=[];$reply_to='';$project_name='';$visitor_name='';$visitor_email='';
  foreach($schema as $f){$t=$f['type'];$k=$f['key'];if(in_array($t,['heading','paragraph','divider','pagebreak'],true))continue;$v=$input[$k]??'';if($t==='calculator'){$calculated=$this->calculate_formula($f['formula']??'',$input);if($calculated===false)wp_send_json_error(['message'=>$this->message('Invalid calculator formula: '.$f['label'],'Некоректна формула калькулятора: '.$f['label'])]);$v=(string)min((float)$f['max'],max((float)$f['min'],$calculated));}elseif(is_array($v))$v=implode(', ',array_map('sanitize_text_field',$v));else $v=sanitize_textarea_field($v);if(!empty($f['required'])&&$v==='')wp_send_json_error(['message'=>$this->message('Required: '.$f['label'],'Обов’язкове поле: '.$f['label'])]);if(in_array($t,['email','subscription'],true)&&$v&&!is_email($v))wp_send_json_error(['message'=>$this->message('Invalid email: '.$f['label'],'Некоректна email-адреса: '.$f['label'])]);if($t==='project_select'){
   $projects=UAF_Integrations::get_projects();$selected_project=absint($v);$matched_project=null;
   if(!is_wp_error($projects))foreach($projects as $project){if((int)$project['id']===$selected_project){$matched_project=$project;break;}}
   if(!$matched_project)wp_send_json_error(['message'=>$this->message('Please choose a valid project.','Оберіть коректний проєкт.')]);
   $v=$matched_project['name'];
  }
  if(in_array($t,['phone','viber','telegram'],true)&&$v!==''&&strlen(preg_replace('/\\D/','',$v))<7)wp_send_json_error(['message'=>$this->message('Enter a valid phone number.','Вкажіть коректний номер телефону.')]);
  $data[$f['label']]=$v;}
  $uploaded_keys=[];$schema_map=[];foreach($schema as $field_schema)$schema_map[$field_schema['key']]=$field_schema;
  if(!empty($_FILES['uaf_fields']['name'])){foreach($_FILES['uaf_fields']['name'] as $key=>$name){if(!$name)continue;$f=['name'=>$name,'type'=>$_FILES['uaf_fields']['type'][$key],'tmp_name'=>$_FILES['uaf_fields']['tmp_name'][$key],'error'=>$_FILES['uaf_fields']['error'][$key],'size'=>$_FILES['uaf_fields']['size'][$key]];if($f['error']!==UPLOAD_ERR_OK||$f['size']>5*1024*1024)wp_send_json_error(['message'=>$this->message('File exceeds 5 MB or upload failed.','Файл перевищує 5 МБ або сталася помилка завантаження.')]);$check=wp_check_filetype_and_ext($f['tmp_name'],$f['name']);if(!in_array($check['ext'],['jpg','jpeg','png','webp','pdf','doc','docx'],true))wp_send_json_error(['message'=>$this->message('File type not allowed.','Цей тип файлу заборонено.')]);if(($schema_map[$key]['type']??'')==='image'&&!in_array($check['ext'],['jpg','jpeg','png','webp'],true))wp_send_json_error(['message'=>$this->message('Only JPG, PNG and WebP images are allowed.','Дозволені лише зображення JPG, PNG та WebP.')]);require_once ABSPATH.'wp-admin/includes/file.php';$up=wp_handle_upload($f,['test_form'=>false]);if(!empty($up['url'])){$files[]=$up['url'];if(!empty($up['file']))$attachments[]=$up['file'];$uploaded_keys[$key]=true;}else wp_send_json_error(['message'=>$this->message('File upload failed.','Не вдалося завантажити файл.')]);}}
  foreach($schema as $field_schema){if(!empty($field_schema['required'])&&in_array($field_schema['type'],['file','image'],true)&&empty($uploaded_keys[$field_schema['key']]))wp_send_json_error(['message'=>$this->message('Required file: '.$field_schema['label'],'Потрібно додати файл: '.$field_schema['label'])]);}
  foreach($schema as $subscription_field){
   if(($subscription_field['type']??'')!=='subscription')continue;
   $raw_subscription_email=$input[$subscription_field['key']]??'';
   $subscription_email=sanitize_email(is_scalar($raw_subscription_email)?(string)$raw_subscription_email:'');
   $subscription_result=$this->subscribe_email($subscription_email);
   if(is_wp_error($subscription_result))wp_send_json_error(['message'=>$subscription_result->get_error_message()]);
  }
  foreach($schema as $field){
   $value=$input[$field['key']]??'';
   if(is_array($value))$value=implode(', ',array_map('sanitize_text_field',$value));
   else $value=sanitize_text_field((string)$value);
   if($field['type']==='email'){$reply_to=sanitize_email($value);$visitor_email=$reply_to;}
   if($field['type']==='project_select')$project_name=$data[$field['label']]??$value;
   if($field['key']==='name')$visitor_name=$value;
  }
  $sent=UAF_Mailer::send($id,$data,$attachments,$reply_to,array('project'=>$project_name,'name'=>$visitor_name,'email'=>$visitor_email));
  if(!$sent)wp_send_json_error(['message'=>$this->message('Mail could not be sent by this server.','Сервер не зміг надіслати листа.')]);
  $sid=wp_insert_post(['post_type'=>'uaf_submission','post_status'=>'private','post_title'=>'Submission '.current_time('mysql')]);if($sid&&!is_wp_error($sid)){update_post_meta($sid,'_uaf_form_title',get_the_title($id));update_post_meta($sid,'_uaf_data',wp_json_encode(['fields'=>$data,'files'=>$files],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));}
  wp_send_json_success(['message'=>UAF_Mailer::get_form_settings($id)['success_message']]);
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
  <hr><h2><?php echo esc_html($this->message('Project list status','Стан списку проєктів')); ?></h2>
  <?php if(is_wp_error($projects)): ?><div class="notice notice-warning inline"><p><?php echo esc_html($projects->get_error_message()); ?></p></div><?php else: ?><p><?php echo esc_html(sprintf($this->message('%d active projects loaded.','Завантажено активних проєктів: %d.'),count($projects))); ?></p><?php endif; ?>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('uaf_refresh_projects'); ?><input type="hidden" name="action" value="uaf_refresh_projects"><button class="button"><?php echo esc_html($this->message('Refresh project list','Оновити список проєктів')); ?></button></form>
  </div><?php
  echo $this->translate_output(ob_get_clean());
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

if(class_exists('WP_Widget')&&!class_exists('UA_Forms_Widget')){
 class UA_Forms_Widget extends WP_Widget{
  public function __construct(){parent::__construct('ua_forms_widget','UA Forms',['description'=>'Display a UA Forms form.']);}
  public function widget($args,$instance){$id=absint($instance['form_id']??0);if(!$id)return;echo $args['before_widget']??'';echo do_shortcode('[ua_form id="'.$id.'"]');echo $args['after_widget']??'';}
  public function form($instance){$uk=strpos(strtolower(get_locale()),'uk')===0;$selected=absint($instance['form_id']??0);$forms=get_posts(['post_type'=>'uaf_form','post_status'=>'publish','numberposts'=>-1]);echo '<p><label for="'.$this->get_field_id('form_id').'">'.($uk?'Форма':'Form').'</label><select class="widefat" id="'.$this->get_field_id('form_id').'" name="'.$this->get_field_name('form_id').'"><option value="0">'.($uk?'Оберіть форму':'Select form').'</option>';foreach($forms as $form)echo '<option value="'.(int)$form->ID.'" '.selected($selected,$form->ID,false).'>'.esc_html($form->post_title).'</option>';echo '</select></p>';}
  public function update($new,$old){return ['form_id'=>absint($new['form_id']??0)];}
 }
}

add_action('plugins_loaded',function(){UA_Forms::instance();});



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

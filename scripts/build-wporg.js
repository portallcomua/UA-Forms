#!/usr/bin/env node
'use strict';
const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..');
const source = path.join(root, 'ua-forms.php');
const output = path.join(root, 'dist', 'wporg', 'ua-forms');
const fail = message => { throw new Error('WordPress.org Free build: ' + message); };
const read = file => fs.readFileSync(file, 'utf8');
const write = (file, value) => { fs.mkdirSync(path.dirname(file), { recursive: true }); fs.writeFileSync(file, value); };
const replaceOnce = (text, oldValue, newValue, label) => {
  const first = text.indexOf(oldValue);
  if (first < 0 || text.indexOf(oldValue, first + oldValue.length) >= 0) fail('expected one occurrence of ' + label);
  return text.slice(0, first) + newValue + text.slice(first + oldValue.length);
};
const replaceRegex = (text, pattern, replacement, label) => {
  const matches = text.match(pattern);
  if (!matches || matches.length !== 1) fail('expected one match for ' + label);
  return text.replace(pattern, replacement);
};

fs.rmSync(output, { recursive: true, force: true });
fs.mkdirSync(output, { recursive: true });

let php = read(source);
php = php.replace("  add_action('init',[$this,'register_paybox_service'],30);\n", '');
php = php.replace("  add_action('admin_post_uaf_refresh_price',[$this,'refresh_price']);\n", '');
php = php.replace("  add_action('uapm_pro_access_changed',[$this,'uapm_access_changed'],10,5);\n", '');
php = replaceRegex(
  php,
  / private function is_local\(\)\{[\s\S]*? private function allowed_install\(\)\{[\s\S]*?\n \}\n(?= public function builder\(\))/,
  "",
  'Free edition access and payment bridge block'
);
php = php.replace("'isPro'=>$this->is_pro()", "'isPro'=>false");
php = php.replace("'calculator'=>'Calculator (Pro)','pagebreak'=>'New page (Pro)',", '');
php = php.replace("'divider','calculator','pagebreak'];", "'divider'];");
php = php.replace("if(in_array($type,['calculator','pagebreak'],true)&&!$this->is_pro())continue;", '');
php = php.replace("  if($t==='pagebreak'){if(!$this->is_pro())return;echo '<div class=\"uaf-page-break\" data-page-break=\"1\"></div>';return;}\n", '');
php = php.replace("elseif($t==='calculator'&&$this->is_pro())echo '<input type=\"number\" name=\"'.esc_attr($n).'\" data-uaf-calculator=\"'.esc_attr($f['formula']).'\" min=\"'.esc_attr($f['min']).'\" max=\"'.esc_attr($f['max']).'\" step=\"'.esc_attr($f['step']).'\" '.$req.' readonly>'", '');
php = php.replace("  ;\n  else{$type=", "  else{$type=");
php = replaceRegex(
  php,
  /if\(\$t==='calculator'\)\{if\(!\$this->is_pro\(\)\)wp_send_json_error\(\['message'=>\$this->message\('Pro access required\.'[\s\S]*?\$v=\(string\)min\(\(float\)\$f\['max'\],max\(\(float\)\$f\['min'\],\$calculated\)\);\}elseif\(is_array\(\$v\)\)/,
  'if(is_array($v))',
  'calculator submission branch'
);
php = replaceRegex(
  php,
  / private function calculate_formula\([\s\S]*?(?= public function handle_subscription_action\(\))/,
  '',
  'server-side calculator implementation'
);
php = replaceRegex(
  php,
  / public function settings\(\)\{[\s\S]*?(?= public function save_settings\(\))/,
  ` public function settings(){
  if(!current_user_can('manage_options'))return;
  ob_start();$s=$this->settings_data();?>
  <div class="wrap uaf-admin"><h1>UA Forms — Settings</h1>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><?php wp_nonce_field('uaf_settings');?><input type="hidden" name="action" value="uaf_settings">
  <h2>Email delivery</h2><table class="form-table"><tr><th>Notification email</th><td><input class="regular-text" type="email" name="email" value="<?php echo esc_attr($s['email']);?>" required><p class="description">Form notifications use WordPress wp_mail(). Delivery depends on your hosting mail service.</p></td></tr></table>
  <p><button class="button button-primary">Save settings</button></p></form>
  <hr><h2>UA Forms Pro</h2><p>Advanced form features are available in the separately distributed Pro edition.</p><p><a class="button" href="https://uaserver.pp.ua/" target="_blank" rel="noopener">UA Forms Pro information</a></p></div><?php
  echo $this->translate_output(ob_get_clean());
 }
`,
  'Free settings screen'
);
php = replaceRegex(
  php,
  / private function get_price\(\)\{[\s\S]*? public function uapm_access_changed\([\s\S]*?\}\n(?=\})/,
  '',
  'Free payment and Pro entitlement methods'
);
php = php.replace("register_activation_hook(__FILE__,function(){add_option('uaf_free_site',strtolower((string)wp_parse_url(home_url(),PHP_URL_HOST)),'','no');});", '');
php = php.replace(/  <\?php if\(!\$this->allowed_install\(\)\):\?><div class="notice notice-warning"><p><b>Free activation hostname does not match this installation\.<\/b>[\s\S]*?<\?php endif;\?>\n/, '');
php = php.replace("if(!$this->allowed_install())wp_send_json_error(['message'=>'Free version is limited to one production website.'],403);", '');
if (php.includes('allowed_install') || php.includes('uaf_free_site') || php.includes('upgrade_url')) fail('Free site restriction code remained');
write(path.join(output, 'ua-forms.php'), php);

let admin = read(path.join(root, 'assets', 'admin.js'));
admin = admin.replace(",calculator:tr('Calculator (Pro)','Калькулятор (PRO)'),pagebreak:tr('New page (Pro)','Нова сторінка (PRO)')", '');
admin = admin.replace(" calculator:tr('Calculates a value from other numeric fields. Pro feature.','Обчислює значення на основі інших числових полів. Функція PRO.'),\n", '');
admin = admin.replace(" pagebreak:tr('Starts the next page of a multi-step form. Pro feature.','Починає наступну сторінку багатокрокової форми. Функція PRO.'),\n", '');
admin = admin.replace(" if(['calculator','pagebreak'].includes(type)&&!UAFAdmin.isPro){alert(tr('This field requires UA Forms Pro.','Це поле доступне у UA Forms PRO.'));return;}\n", '');
admin = admin.replace(/ if\(f\.type==='calculator'\)h\+=[\s\S]*?;\n \$p\.html\(h\);/, "\n $p.html(h);");
write(path.join(output, 'assets', 'admin.js'), admin);

let front = read(path.join(root, 'assets', 'front.js'));
front = replaceRegex(front, /function parseMath\([\s\S]*?(?=document\.addEventListener\('submit')/, '', 'Pro calculator and multi-page front-end code');
if (/\$this->is_pro\(|calculate_formula|data-uaf-calculator|data-page-break|upb_register_service|UAPM\\PayBox/.test(php)) fail('Pro entitlement/payment code remained in the Free PHP build');
if (/calculator|pagebreak|UAFAdmin\.isPro/.test(admin)) fail('Pro field code remained in the Free builder script');
if (/function parseMath|setupWizard|setupCalculator|data-uaf-calculator/.test(front)) fail('Pro front-end code remained in the Free script');
write(path.join(output, 'assets', 'front.js'), front);

for (const file of ['admin.css', 'front.css', 'block.js']) {
  fs.copyFileSync(path.join(root, 'assets', file), path.join(output, 'assets', file));
}
fs.copyFileSync(path.join(root, 'readme.txt'), path.join(output, 'readme.txt'));
if (fs.existsSync(path.join(root, 'languages'))) {
  fs.cpSync(path.join(root, 'languages'), path.join(output, 'languages'), { recursive: true });
}
if (fs.existsSync(path.join(root, 'includes'))) {
  fs.cpSync(path.join(root, 'includes'), path.join(output, 'includes'), { recursive: true });
}
fs.rmSync(path.join(output, 'includes', 'class-uaf-github-updater.php'), { force: true });
console.log('Built WordPress.org Free source in dist/wporg/ua-forms');

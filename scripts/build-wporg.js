#!/usr/bin/env node
'use strict';

const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..');
const output = path.join(root, 'dist', 'wporg', 'ua-forms');
const fail = message => { throw new Error('WordPress.org Free build: ' + message); };
const read = file => fs.readFileSync(file, 'utf8');
const write = (file, value) => {
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, value);
};
const replaceRequired = (source, pattern, replacement, label) => {
  if (!pattern.test(source)) fail('could not locate ' + label);
  return source.replace(pattern, replacement);
};

fs.rmSync(output, { recursive: true, force: true });
fs.mkdirSync(output, { recursive: true });
fs.mkdirSync(path.join(output, 'assets'), { recursive: true });

let php = read(path.join(root, 'ua-forms.php'));

// WordPress.org Free keeps the complete form builder and all non-payment form features.
// Only the central paid checkout/entitlement bridge and the private GitHub updater are removed.
php = php.replace("  add_action('init',[$this,'register_paybox_service'],30);\\n", '');
php = php.replace("  add_action('admin_post_uaf_refresh_price',[$this,'refresh_price']);\\n", '');
php = php.replace("  add_action('uapm_pro_access_changed',[$this,'uapm_access_changed'],10,5);\\n", '');
php = php.replace(
  /  if\(file_exists\(UAF_PATH\.?'includes\/class-uaf-github-updater\.php'\)\)[\s\S]*?\n /,
  ' '
);
php = replaceRequired(
  php,
  / public function register_paybox_service\(\)\{[\s\S]*? private function is_pro\(\)\{[\s\S]*?\n \}\n(?= public function builder\(\))/,
  '',
  'Pay Box registration and Pro entitlement methods'
);
php = php.replace("'isPro'=>$this->is_pro()", "'isPro'=>false");
php = replaceRequired(
  php,
  / public function settings\(\)\{[\s\S]*?(?= public function save_settings\(\))/,
  ` public function settings(){
  if(!current_user_can('manage_options'))return;
  ob_start();$s=$this->settings_data();?>
  <div class="wrap uaf-admin"><h1>UA Forms — Settings</h1>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php'));?>"><?php wp_nonce_field('uaf_settings');?><input type="hidden" name="action" value="uaf_settings">
  <h2>Email delivery</h2><table class="form-table"><tr><th>Notification email</th><td><input class="regular-text" type="email" name="email" value="<?php echo esc_attr($s['email']);?>" required><p class="description">Form notifications use WordPress wp_mail(). Delivery depends on your hosting mail service.</p></td></tr></table>
  <p><button class="button button-primary">Save settings</button></p></form></div><?php
  echo $this->translate_output(ob_get_clean());
 }
`,
  'Free settings screen'
);
php = replaceRequired(
  php,
  / private function get_price\(\)\{[\s\S]*?(?=\n\})/,
  '',
  'remaining Pay Box pricing and checkout methods'
);
php = php.replace(
  /  if\(file_exists\(UAF_PATH\s*\.\s*'includes\/class-uaf-github-updater\.php'\)\)\s*\{[\s\S]*?\n  \}\n/,
  ''
);

if (/upb_register_service|upb_check_user_premium|UAPM\\\\PayBox|class-uaf-github-updater|uaf_pro_user_id|allowed_install|uaf_free_site/.test(php)) {
  fail('paid checkout, private updater, or hostname lock remained in Free PHP');
}

write(path.join(output, 'ua-forms.php'), php);
fs.copyFileSync(path.join(root, 'readme.txt'), path.join(output, 'readme.txt'));

for (const file of ['admin.css', 'admin.js', 'front.css', 'front.js', 'block.js']) {
  fs.copyFileSync(path.join(root, 'assets', file), path.join(output, 'assets', file));
}
if (fs.existsSync(path.join(root, 'languages'))) {
  fs.cpSync(path.join(root, 'languages'), path.join(output, 'languages'), { recursive: true });
}
if (fs.existsSync(path.join(root, 'includes'))) {
  fs.cpSync(path.join(root, 'includes'), path.join(output, 'includes'), { recursive: true });
}
fs.rmSync(path.join(output, 'includes', 'class-uaf-github-updater.php'), { force: true });

const requiredFiles = [
  'ua-forms.php',
  'readme.txt',
  'assets/admin.js',
  'assets/front.js',
  'includes/class-uaf-i18n.php',
  'includes/class-uaf-integrations.php'
];
for (const file of requiredFiles) {
  if (!fs.existsSync(path.join(output, file))) fail('missing required file ' + file);
}
console.log('Built WordPress.org Free source in dist/wporg/ua-forms');

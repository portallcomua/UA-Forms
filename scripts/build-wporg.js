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
let adminPhp = read(path.join(root, 'includes', 'class-uaf-admin.php'));

// Free keeps all form functionality, but excludes the Pro Pay Box bridge and
// the private GitHub updater from both the entry point and admin controller.
php = php.split(String.fromCharCode(10)).filter(line =>
  !line.includes("if (file_exists(UAF_PATH . 'includes/class-uaf-paybox.php')) {") &&
  !line.includes("require_once UAF_PATH . 'includes/class-uaf-paybox.php';") &&
  !line.includes("if (class_exists('UAF_PayBox')) {") &&
  !line.includes("UAF_PayBox::boot();")
).join(String.fromCharCode(10));

adminPhp = adminPhp.split(String.fromCharCode(10)).filter(line =>
  !line.includes("add_action('admin_post_uaf_check_updates',[$this,'check_updates']);") &&
  !line.includes("if(file_exists(UAF_PATH.'includes/class-uaf-github-updater.php'))") &&
  !line.includes("if (class_exists('UAF_PayBox')) : UAF_PayBox::render_settings(); endif;")
).join(String.fromCharCode(10));

adminPhp = replaceRequired(
  adminPhp,
  / public function register_paybox_service\(\)\{[\s\S]*?(?= public function builder\(\))/,
  '',
  'Pay Box service registration methods'
);

const checkStart = adminPhp.indexOf(' public function check_updates(){');
const checkEnd = adminPhp.indexOf(' public function refresh_projects(){', checkStart);
if (checkStart < 0 || checkEnd < 0) fail('could not remove the private GitHub update-check handler');
adminPhp = adminPhp.slice(0, checkStart) + adminPhp.slice(checkEnd);

adminPhp = adminPhp.split(String.fromCharCode(10)).filter(line =>
  !line.includes("if(class_exists('UAF_GitHub_Updater')):")
).join(String.fromCharCode(10));

const payboxStart = adminPhp.indexOf(' private function get_price(){');
const classClose = adminPhp.lastIndexOf('\n}');
if (payboxStart < 0 || classClose < payboxStart) fail('could not locate all Pay Box helper methods');
adminPhp = adminPhp.slice(0, payboxStart) + adminPhp.slice(classClose);

if (
  /upb_|UAF_PayBox|UAF_GitHub_Updater|class-uaf-github-updater|uaf_pro_user_id|allowed_install|uaf_free_site/.test(php + adminPhp) ||
  (php + adminPhp).includes('UAPM\\\\PayBox')
) {
  fail('paid checkout, private updater, or hostname lock remained in Free PHP');
}

write(path.join(output, 'ua-forms.php'), php);
write(path.join(output, 'includes', 'class-uaf-admin.php'), adminPhp);
fs.copyFileSync(path.join(root, 'readme.txt'), path.join(output, 'readme.txt'));

for (const file of ['admin.css', 'admin.js', 'builder-v2.js', 'front.css', 'front.js', 'block.js']) {
  fs.copyFileSync(path.join(root, 'assets', file), path.join(output, 'assets', file));
}
if (fs.existsSync(path.join(root, 'languages'))) {
  fs.cpSync(path.join(root, 'languages'), path.join(output, 'languages'), { recursive: true });
}
if (fs.existsSync(path.join(root, 'includes'))) {
  fs.cpSync(path.join(root, 'includes'), path.join(output, 'includes'), { recursive: true });
}
fs.rmSync(path.join(output, 'includes', 'class-uaf-github-updater.php'), { force: true });
fs.rmSync(path.join(output, 'includes', 'class-uaf-paybox.php'), { force: true });

const requiredFiles = [
  'ua-forms.php',
  'readme.txt',
  'assets/admin.js',
  'assets/builder-v2.js',
  'assets/front.js',
  'includes/class-uaf-i18n.php',
  'includes/class-uaf-integrations.php',
  'includes/class-uaf-schema.php',
  'includes/class-uaf-templates.php',
  'includes/class-uaf-mailer.php',
  'includes/class-uaf-renderer.php',
  'includes/class-uaf-subscriptions.php',
  'includes/class-uaf-builder.php',
  'includes/class-uaf-widget.php',
  'includes/class-uaf-admin.php',
  'includes/class-uaf-admin-promo.php'
];
for (const file of requiredFiles) {
  if (!fs.existsSync(path.join(output, file))) fail('missing required file ' + file);
}
console.log('Built WordPress.org Free source in dist/wporg/ua-forms');

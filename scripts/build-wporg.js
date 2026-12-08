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

/**
 * Remove a PHP braced block while respecting quoted strings and comments.
 *
 * @param {string} source PHP source.
 * @param {RegExp} condition Pattern that identifies the opening if statement.
 * @param {string} label Description used in build errors.
 * @returns {string} Updated source.
 */
function removeIfBlock(source, condition, label) {
  const match = source.match(condition);
  if (!match) {
    fail('could not locate ' + label);
  }

  const openingBrace = source.indexOf('{', match.index);
  if (openingBrace < 0) {
    fail('could not locate opening brace for ' + label);
  }

  let depth = 0;
  let quote = '';
  let lineComment = false;
  let blockComment = false;

  for (let index = openingBrace; index < source.length; index++) {
    const current = source[index];
    const next = source[index + 1];

    if (lineComment) {
      if (current === '\n') {
        lineComment = false;
      }
      continue;
    }
    if (blockComment) {
      if (current === '*' && next === '/') {
        blockComment = false;
        index++;
      }
      continue;
    }
    if (quote) {
      if (current === '\\') {
        index++;
      } else if (current === quote) {
        quote = '';
      }
      continue;
    }

    if (current === '/' && next === '/') {
      lineComment = true;
      index++;
      continue;
    }
    if (current === '/' && next === '*') {
      blockComment = true;
      index++;
      continue;
    }
    if (current === '#' ) {
      lineComment = true;
      continue;
    }
    if (current === "'" || current === '"') {
      quote = current;
      continue;
    }
    if (current === '{') {
      depth++;
    } else if (current === '}') {
      depth--;
      if (depth === 0) {
        return source.slice(0, match.index) + source.slice(index + 1);
      }
    }
  }

  fail('could not find closing brace for ' + label);
}

/**
 * Remove a method and its immediately preceding docblock, if present.
 *
 * @param {string} source PHP source.
 * @param {string} method Method name.
 * @returns {string} Updated source.
 */
function removeMethod(source, method) {
  const pattern = new RegExp('^[\\t ]*(?:public|protected|private)\\s+function\\s+' + method + '\\s*\\([^)]*\\)\\s*\\{', 'm');
  const match = source.match(pattern);
  if (!match) {
    fail('could not locate method ' + method);
  }

  const openingBrace = source.indexOf('{', match.index);
  let depth = 0;
  let quote = '';
  let lineComment = false;
  let blockComment = false;
  let end = -1;

  for (let index = openingBrace; index < source.length; index++) {
    const current = source[index];
    const next = source[index + 1];

    if (lineComment) {
      if (current === '\n') lineComment = false;
      continue;
    }
    if (blockComment) {
      if (current === '*' && next === '/') {
        blockComment = false;
        index++;
      }
      continue;
    }
    if (quote) {
      if (current === '\\\\') index++;
      else if (current === quote) quote = '';
      continue;
    }
    if (current === '/' && next === '/') {
      lineComment = true;
      index++;
      continue;
    }
    if (current === '/' && next === '*') {
      blockComment = true;
      index++;
      continue;
    }
    if (current === '#') {
      lineComment = true;
      continue;
    }
    if (current === "'" || current === '"') {
      quote = current;
      continue;
    }
    if (current === '{') depth++;
    if (current === '}') {
      depth--;
      if (depth === 0) {
        end = index + 1;
        break;
      }
    }
  }

  if (end < 0) {
    fail('could not find end of method ' + method);
  }

  let start = match.index;
  const prefix = source.slice(0, start);
  const docStart = prefix.lastIndexOf('/**');
  const docEnd = prefix.lastIndexOf('*/');
  if (docStart >= 0 && docEnd > docStart && /^\\s*$/.test(prefix.slice(docEnd + 2))) {
    start = docStart;
  }

  return source.slice(0, start) + source.slice(end);
}

/**
 * Remove a PHP alternative-syntax if block, including nested if/endif blocks.
 *
 * @param {string} source PHP source.
 * @param {RegExp} condition Pattern identifying the opening if statement.
 * @param {number} endifCount Number of matching endif statements.
 * @param {string} label Description used in build errors.
 * @returns {string} Updated source.
 */
function removeAlternativeIf(source, condition, endifCount, label) {
  const match = source.match(condition);
  if (!match) {
    fail('could not locate ' + label);
  }

  let cursor = match.index;
  for (let count = 0; count < endifCount; count++) {
    cursor = source.indexOf('endif;', cursor);
    if (cursor < 0) {
      fail('could not locate closing endif for ' + label);
    }
    cursor += 'endif;'.length;
  }

  return source.slice(0, match.index) + source.slice(cursor);
}

fs.rmSync(output, { recursive: true, force: true });
fs.mkdirSync(output, { recursive: true });
fs.mkdirSync(path.join(output, 'assets'), { recursive: true });

let php = read(path.join(root, 'ua-forms.php'));
let adminPhp = read(path.join(root, 'includes', 'class-uaf-admin.php'));
let builderPhp = read(path.join(root, 'includes', 'class-uaf-builder.php'));
let rendererPhp = read(path.join(root, 'includes', 'class-uaf-renderer.php'));
let mailerPhp = read(path.join(root, 'includes', 'class-uaf-mailer.php'));

// Free retains form functionality but never loads Pro payments or the private updater.
php = removeIfBlock(
  php,
  /if\s*\(\s*file_exists\s*\(\s*UAF_PATH\s*\.\s*['"]includes\/class-uaf-paybox\.php['"]\s*\)\s*\)\s*\{/,
  'Pay Box loader'
);
php = removeIfBlock(
  php,
  /if\s*\(\s*class_exists\s*\(\s*['"]UAF_PayBox['"]\s*\)\s*\)\s*\{/,
  'Pay Box boot hook'
);

adminPhp = adminPhp.replace(
  /^\s*add_action\s*\(\s*['"]admin_post_uaf_check_updates['"]\s*,\s*array\s*\(\s*\$this\s*,\s*['"]check_updates['"]\s*\)\s*\)\s*;\s*$/gm,
  ''
);
adminPhp = removeIfBlock(
  adminPhp,
  /if\s*\(\s*file_exists\s*\(\s*UAF_PATH\s*\.\s*['"]includes\/class-uaf-github-updater\.php['"]\s*\)\s*\)\s*\{/,
  'private GitHub updater loader'
);
adminPhp = removeMethod(adminPhp, 'check_updates');
adminPhp = removeAlternativeIf(
  adminPhp,
  /if\s*\(\s*class_exists\s*\(\s*['"]UAF_GitHub_Updater['"]\s*\)\s*\)\s*:/,
  2,
  'private GitHub update-check interface'
);
adminPhp = removeAlternativeIf(
  adminPhp,
  /if\s*\(\s*class_exists\s*\(\s*['"]UAF_PayBox['"]\s*\)\s*\)\s*:/,
  1,
  'Pro payment settings interface'
);

// Calculator remains a Pro-only field; multi-page forms and all other fields stay Free.
adminPhp = adminPhp.replace(
  /if\s*\(\s*class_exists\s*\(\s*['"]UAF_PayBox['"]\s*\)\s*&&\s*UAF_PayBox::is_premium\s*\(\s*\)\s*\)\s*\{\s*\$palette_fields\['calculator'\]\s*=\s*[^;]+;\s*\}/,
  ''
);
builderPhp = builderPhp.replace(
  /return\s+class_exists\s*\(\s*['"]UAF_PayBox['"]\s*\)\s*&&\s*UAF_PayBox::is_premium\s*\(\s*\)\s*;/,
  'return false;'
);
rendererPhp = rendererPhp.replace(
  /\(\s*!\s*class_exists\s*\(\s*['"]UAF_PayBox['"]\s*\)\s*\|\|\s*!\s*UAF_PayBox::is_premium\s*\(\s*\)\s*\)/g,
  'true'
);
mailerPhp = mailerPhp.replace(
  /\(\s*!\s*class_exists\s*\(\s*['"]UAF_PayBox['"]\s*\)\s*\|\|\s*!\s*UAF_PayBox::is_premium\s*\(\s*\)\s*\)/g,
  'true'
);

if (/UAF_PayBox|UAF_GitHub_Updater|upb_|allowed_install|uaf_free_site/.test(adminPhp + builderPhp + rendererPhp + mailerPhp)) {
  fail('Pro-only payment or updater code remained in Free admin/builder PHP');
}
if (
  /upb_|UAF_PayBox|UAF_GitHub_Updater|class-uaf-github-updater|uaf_pro_user_id|allowed_install|uaf_free_site/.test(php + adminPhp + builderPhp + rendererPhp + mailerPhp) ||
  (php + adminPhp).includes('UAPM\\\\PayBox')
) {
  fail('paid checkout, private updater, or hostname lock remained in Free PHP');
}

write(path.join(output, 'ua-forms.php'), php);
write(path.join(output, 'includes', 'class-uaf-admin.php'), adminPhp);
write(path.join(output, 'includes', 'class-uaf-builder.php'), builderPhp);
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
// Copy sanitized PHP modules after the directory copy so Pro source cannot overwrite them.
write(path.join(output, 'includes', 'class-uaf-admin.php'), adminPhp);
write(path.join(output, 'includes', 'class-uaf-builder.php'), builderPhp);
write(path.join(output, 'includes', 'class-uaf-renderer.php'), rendererPhp);
write(path.join(output, 'includes', 'class-uaf-mailer.php'), mailerPhp);
fs.rmSync(path.join(output, 'includes', 'class-uaf-github-updater.php'), { force: true });
fs.rmSync(path.join(output, 'includes', 'class-uaf-paybox.php'), { force: true });

for (const file of fs.readdirSync(path.join(output, 'includes'))) {
  if (!file.endsWith('.php')) continue;
  const source = read(path.join(output, 'includes', file));
  if (/upb_|UAF_PayBox|UAF_GitHub_Updater|class-uaf-github-updater|allowed_install|uaf_free_site/.test(source)) {
    fail('Pro-only payment or updater code remained in includes/' + file);
  }
}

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

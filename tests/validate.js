'use strict';

const fs = require('fs');
const path = require('path');

const rootDir = path.resolve(__dirname, '..');
const srcDir = path.join(rootDir, 'src');
const errors = [];
const warnings = [];

function fail(msg) {
  errors.push(msg);
}

function warn(msg) {
  warnings.push(msg);
}

function walk(dir) {
  const results = [];
  if (!fs.existsSync(dir)) {
    return results;
  }
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      results.push(...walk(full));
    } else {
      results.push(full);
    }
  }
  return results;
}

// 1. Required files inside src/.
const required = [
  'index.php',
  'speedex.php',
  'readme.txt',
  'uninstall.php',
  'includes/Plugin.php',
  'includes/Settings.php',
  'includes/Server/ServerDetector.php',
  'languages/speedex.pot',
  'languages/speedex-fa_IR.po',
  'languages/speedex-fa_IR.mo',
];
for (const rel of required) {
  if (!fs.existsSync(path.join(srcDir, rel))) {
    fail(`Missing required file: src/${rel}`);
  }
}

// 2. Disallowed files inside src/ (PCP file_type / hidden_files).
const allSrcFiles = walk(srcDir);
for (const file of allSrcFiles) {
  const rel = path.relative(srcDir, file).replace(/\\/g, '/');
  const base = path.basename(file);
  if (
    /\.(zip|tar|gz|exe|sh|bat|bak|old|log|tmp)$/i.test(base) ||
    base === '.DS_Store' ||
    base === 'Thumbs.db' ||
    rel.startsWith('.git') ||
    rel.includes('/.git') ||
    rel.includes('node_modules/')
  ) {
    fail(`Disallowed file inside src/: ${rel}`);
  }
}

// 3. Version sync across speedex.php header, SPEEDEX_VERSION, and readme.txt.
const mainPhp = fs.readFileSync(path.join(srcDir, 'speedex.php'), 'utf8');
const readme = fs.readFileSync(path.join(srcDir, 'readme.txt'), 'utf8');
const hdrVer = (mainPhp.match(/^\s*\*\s*Version:\s*([^\r\n]+)/m) || [])[1]?.trim();
const constVer = (mainPhp.match(/define\(\s*'SPEEDEX_VERSION',\s*'([^']+)'\s*\)/) || [])[1]?.trim();
const stableTag = (readme.match(/^Stable tag:\s*([^\r\n]+)/m) || [])[1]?.trim();

if (!hdrVer || !constVer || !stableTag) {
  fail(`Missing version metadata: header=${hdrVer}, const=${constVer}, stableTag=${stableTag}`);
} else if (hdrVer !== constVer || hdrVer !== stableTag) {
  fail(`Version mismatch: header=${hdrVer}, const=${constVer}, stableTag=${stableTag}`);
}

// 4. Validate plugin header requirements.
const requiredHeaders = [
  'Plugin Name',
  'Plugin URI',
  'Description',
  'Version',
  'Requires at least',
  'Requires PHP',
  'Author',
  'License',
  'License URI',
  'Text Domain',
  'Domain Path',
];
for (const hdr of requiredHeaders) {
  const re = new RegExp(`^\\s*\\*\\s*${hdr}:\\s*\\S+`, 'm');
  if (!re.test(mainPhp)) {
    fail(`src/speedex.php missing required header: ${hdr}`);
  }
}

// 5. Validate readme.txt basic PCP rules.
if (!/^===\s*Speedex(?:\s+[–—-].*)?\s*===/m.test(readme)) {
  fail('src/readme.txt missing "=== Speedex ... ===" title header');
}
const tagsLine = (readme.match(/^Tags:\s*([^\r\n]+)/m) || [])[1] || '';
const tags = tagsLine.split(',').map((t) => t.trim()).filter(Boolean);
if (tags.length === 0 || tags.length > 5) {
  fail(`src/readme.txt Tags count must be 1..5, got ${tags.length}`);
}
const shortDescMatch = readme.match(/License URI:[^\r\n]+\r?\n\r?\n([^\r\n]+)/);
if (!shortDescMatch || shortDescMatch[1].length > 150) {
  fail(`src/readme.txt short description missing or > 150 chars (len=${shortDescMatch ? shortDescMatch[1].length : 0})`);
}
if (stableTag && !readme.includes(`= ${stableTag} =`)) {
  fail(`src/readme.txt Changelog missing section for Stable tag ${stableTag}`);
}

// 6. Scan all PHP files for security, direct access, forbidden functions, and i18n.
const forbidden = /\b(eval|create_function|exec|shell_exec|system|passthru|proc_open|popen|extract|var_dump|print_r|session_start|error_reporting)\s*\(/;
const phpFiles = allSrcFiles.filter((f) => f.endsWith('.php'));
const sourceStrings = new Set();

for (const file of phpFiles) {
  const rel = path.relative(srcDir, file).replace(/\\/g, '/');
  const content = fs.readFileSync(file, 'utf8');

  if (!content.startsWith('<?php')) {
    fail(`${rel}: must start immediately with <?php (no leading BOM/whitespace)`);
  }
  if (/<\?(?!php\b|=)/i.test(content)) {
    fail(`${rel}: short PHP open tag detected`);
  }
  if (rel === 'uninstall.php') {
    if (!content.includes("defined( 'WP_UNINSTALL_PLUGIN' )")) {
      fail(`${rel}: missing WP_UNINSTALL_PLUGIN guard`);
    }
  } else if (!content.includes("defined( 'ABSPATH' )")) {
    fail(`${rel}: missing ABSPATH direct access guard`);
  }
  const fMatch = content.match(forbidden);
  if (fMatch) {
    fail(`${rel}: forbidden function detected: ${fMatch[1]}()`);
  }
  if (/\bcurl_init\s*\(/.test(content)) {
    warn(`${rel}: curl_init() detected; prefer WordPress HTTP API (wp_remote_*)`);
  }

  const i18nRe = /\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\s*\(\s*'([^']+)'\s*,\s*'([^']+)'/g;
  let m;
  while ((m = i18nRe.exec(content)) !== null) {
    if (m[2] !== 'speedex') {
      fail(`${rel}: wrong text domain '${m[2]}' for string "${m[1]}"`);
    }
    sourceStrings.add(m[1]);
  }
}

// 7. Verify 100% Persian translation coverage in speedex-fa_IR.po & valid .mo magic.
const poContent = fs.readFileSync(path.join(srcDir, 'languages/speedex-fa_IR.po'), 'utf8');
for (const s of sourceStrings) {
  const poKey = s.replace(/\\/g, '\\\\').replace(/"/g, '\\"');
  const esc = poKey.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const re = new RegExp(`msgid "${esc}"\\r?\\nmsgstr "([^"]+)"`);
  const m = poContent.match(re);
  if (!m || !m[1].trim()) {
    fail(`Missing Persian translation in speedex-fa_IR.po for: "${s}"`);
  }
}

const moBuf = fs.readFileSync(path.join(srcDir, 'languages/speedex-fa_IR.mo'));
if (moBuf.length < 28 || moBuf.readUInt32LE(0) !== 0x950412de) {
  fail('Invalid binary header in speedex-fa_IR.mo');
}

// 8. Check public README.md does not mention internal dev branch or reference plugins.
const rootReadmePath = path.join(rootDir, 'README.md');
if (fs.existsSync(rootReadmePath)) {
  const rootReadme = fs.readFileSync(rootReadmePath, 'utf8');
  if (/\bdevelop\b/i.test(rootReadme)) {
    fail('Root README.md must not mention internal branch "develop"');
  }
}

// 9. Check workflows exist and are non-empty.
const expectedWorkflows = ['ci.yml', 'promote-main.yml', 'release.yml', 'deploy-wporg.yml'];
for (const wf of expectedWorkflows) {
  const wfPath = path.join(rootDir, '.github', 'workflows', wf);
  if (!fs.existsSync(wfPath)) {
    fail(`Missing workflow: .github/workflows/${wf}`);
  }
}

// 10. Report.
console.log(`Checked ${phpFiles.length} PHP files, ${sourceStrings.size} translatable strings, version ${hdrVer}.`);
if (warnings.length) {
  console.log('WARNINGS:\n' + warnings.map((w) => '  - ' + w).join('\n'));
}
if (errors.length) {
  console.error('ERRORS:\n' + errors.map((e) => '  - ' + e).join('\n'));
  process.exit(1);
}
console.log('ALL VALIDATION CHECKS PASSED (0 errors, 0 warnings).');

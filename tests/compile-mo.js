'use strict';

const fs = require('fs');
const path = require('path');

function unescapePo(str) {
  return str
    .replace(/\\n/g, '\n')
    .replace(/\\t/g, '\t')
    .replace(/\\r/g, '\r')
    .replace(/\\"/g, '"')
    .replace(/\\\\/g, '\\');
}

function parsePo(content) {
  const lines = content.split(/\r?\n/);
  const entries = [];
  let mode = null;
  let msgid = null;
  let msgstr = null;

  function flush() {
    if (msgid !== null && msgstr !== null) {
      entries.push([msgid, msgstr]);
    }
    msgid = null;
    msgstr = null;
    mode = null;
  }

  for (const rawLine of lines) {
    const line = rawLine.trim();
    if (line === '') {
      flush();
      continue;
    }
    if (line.startsWith('#')) {
      continue;
    }
    if (line.startsWith('msgid ')) {
      flush();
      mode = 'msgid';
      const m = line.match(/^msgid\s+"(.*)"$/);
      msgid = m ? unescapePo(m[1]) : '';
    } else if (line.startsWith('msgstr ')) {
      mode = 'msgstr';
      const m = line.match(/^msgstr\s+"(.*)"$/);
      msgstr = m ? unescapePo(m[1]) : '';
    } else if (line.startsWith('"') && line.endsWith('"')) {
      const val = unescapePo(line.slice(1, -1));
      if (mode === 'msgid' && msgid !== null) {
        msgid += val;
      }
      if (mode === 'msgstr' && msgstr !== null) {
        msgstr += val;
      }
    }
  }
  flush();
  return entries;
}

function buildMo(entries) {
  const filtered = entries
    .filter(([k, v]) => k === '' || v !== '')
    .map(([k, v]) => [Buffer.from(k, 'utf8'), Buffer.from(v, 'utf8')])
    .sort((a, b) => Buffer.compare(a[0], b[0]));

  const count = filtered.length;
  const headerSize = 28;
  const origTableOffset = headerSize;
  const transTableOffset = origTableOffset + count * 8;
  let dataOffset = transTableOffset + count * 8;

  const origTable = Buffer.alloc(count * 8);
  const transTable = Buffer.alloc(count * 8);
  const dataChunks = [];

  for (let i = 0; i < count; i++) {
    const kBuf = filtered[i][0];
    origTable.writeUInt32LE(kBuf.length, i * 8);
    origTable.writeUInt32LE(dataOffset, i * 8 + 4);
    dataChunks.push(kBuf, Buffer.from([0]));
    dataOffset += kBuf.length + 1;
  }

  for (let i = 0; i < count; i++) {
    const vBuf = filtered[i][1];
    transTable.writeUInt32LE(vBuf.length, i * 8);
    transTable.writeUInt32LE(dataOffset, i * 8 + 4);
    dataChunks.push(vBuf, Buffer.from([0]));
    dataOffset += vBuf.length + 1;
  }

  const header = Buffer.alloc(headerSize);
  header.writeUInt32LE(0x950412de, 0);
  header.writeUInt32LE(0, 4);
  header.writeUInt32LE(count, 8);
  header.writeUInt32LE(origTableOffset, 12);
  header.writeUInt32LE(transTableOffset, 16);
  header.writeUInt32LE(0, 20);
  header.writeUInt32LE(0, 24);

  return Buffer.concat([header, origTable, transTable, ...dataChunks]);
}

const defaultPo = path.resolve(__dirname, '..', 'src', 'languages', 'speedex-fa_IR.po');
const defaultMo = path.resolve(__dirname, '..', 'src', 'languages', 'speedex-fa_IR.mo');
const poPath = process.argv[2] ? path.resolve(process.argv[2]) : defaultPo;
const moPath = process.argv[3] ? path.resolve(process.argv[3]) : defaultMo;

const entries = parsePo(fs.readFileSync(poPath, 'utf8'));
const moBuf = buildMo(entries);
fs.writeFileSync(moPath, moBuf);
console.log(`Compiled ${path.relative(process.cwd(), moPath)} (${entries.length} entries, ${moBuf.length} bytes).`);

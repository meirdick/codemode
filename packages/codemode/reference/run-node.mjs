#!/usr/bin/env node
// Reference harness of the code mode contract, version 1 (SPEC.md rule 1.3 and section 16).
//
// It runs one program on node 26.13 with TZ=UTC and LANG=en_US.UTF-8 and gives the outcome
// that conformance compares. It does every rule of sections 3 to 10 and 13 that changes an
// outcome. It is a measuring harness, not a sandbox: do not run untrusted programs with it.
//
// Command line (one JSON line out, {"type":"outcome",...}):
//
//   node run-node.mjs <program.js | -> --tools <fakes.mjs> [options]
//   node run-node.mjs <program.js> --bridge stdio [--tool-names a,b] [options]
//
//   --tools <fakes.mjs>   An ES module. Its default export maps tool names to functions
//                         (args) => value | Promise<value>. A function that throws gives a
//                         tool error with the thrown message. An export `hidden` (list of
//                         names) keeps names out of `tools` (a hidden tool).
//   --bridge stdio        Tool calls go over stdin and stdout (see PROTOCOL below).
//   --tool-names a,b      The names of `tools` in stdio mode.
//   --timeout-ms N  --max-tool-calls N  --max-output-bytes N  --max-memory-bytes N
//   --now-ms N  --seed N  The program inputs (section 9). Missing: host clock, random seed.
//
// Outcome: { type: "outcome", ok, json, noValue, logs, error: { type, message, line, column } | null,
//            toolCalls, journal: [{ name, arguments, result } | { name, arguments, error }],
//            inputs: { nowMs, seed }, durationMs, aborted? }
//
// PROTOCOL of --bridge stdio. The harness writes one line per tool call:
//   {"type":"call","name":"get_user","arguments":{...}}
// and reads one line back:
//   {"ok":true,"json":"<JSON text of the value>"} | {"ok":false,"message":"..."} | {"abort":true}
// After the run it writes the outcome line and exits. On abort the outcome has "aborted": true.
//
// The harness re-runs itself with TZ=UTC, LANG=en_US.UTF-8 and no LC_* variable when the
// environment differs. It refuses a node other than 26.13 unless CODEMODE_REFERENCE_ANY_NODE=1.
//
// The first import turns core dumps off for the process (no-core-dump.mjs, README "No core dumps").

import './no-core-dump.mjs';
import { Worker, isMainThread, parentPort, workerData } from 'node:worker_threads';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL, fileURLToPath } from 'node:url';
import { spawnSync } from 'node:child_process';
import { createInterface } from 'node:readline';
import { types as utilTypes } from 'node:util';
import vm from 'node:vm';
import * as acorn from './vendor/acorn/acorn.mjs';

export const NODE_VERSION = '26.13';
export const ICU_VERSION = '78.3';
export const TZ_VERSION = '2026e';
export const PROFILE = JSON.parse(readFileSync(new URL('./profile.json', import.meta.url), 'utf8'));
export const DEFAULT_LIMITS = Object.freeze({ timeoutMs: 10000, maxToolCalls: 50, maxOutputBytes: 65536, maxMemoryBytes: 67108864 });
const MAX_SEED = 4294967295;
const MAX_MESSAGE_BYTES = 4096;
const SELF = new URL(import.meta.url);

export function message(key, values = {}) {
  return PROFILE.messages[key].replace(/\{(\w+)\}/g, (marker, name) => (name in values ? String(values[name]) : marker));
}

// ---------------------------------------------------------------------------------------------
// Command line

async function cli() {
  const lcKeys = Object.keys(process.env).filter((k) => k.startsWith('LC_'));
  if (process.env.TZ !== 'UTC' || process.env.LANG !== 'en_US.UTF-8' || lcKeys.length > 0) {
    const env = { ...process.env, TZ: 'UTC', LANG: 'en_US.UTF-8' };
    for (const k of lcKeys) delete env[k];
    const r = spawnSync(process.execPath, [fileURLToPath(SELF), ...process.argv.slice(2)], { env, stdio: 'inherit' });
    process.exit(r.status ?? 2);
  }
  const fail = (text) => {
    process.stderr.write(`run-node: ${text}\n`);
    process.exit(2);
  };
  const versionProblem = checkVersions();
  if (versionProblem && process.env.CODEMODE_REFERENCE_ANY_NODE !== '1') fail(`${versionProblem} Set CODEMODE_REFERENCE_ANY_NODE=1 to run anyway; the outcome is then not the reference.`);

  const args = process.argv.slice(2);
  const opts = { limits: {} };
  const positional = [];
  const numberOf = (flag, text, min = -Infinity, max = Infinity) => {
    if (!/^-?\d+$/.test(text ?? '')) fail(`${flag} takes an integer, got ${text}.`);
    const n = Number(text);
    // Rule 2.4: the floors of Limits. Rule 2.4 and 9.2: a seed of 0 to 4294967295.
    if (n < min || n > max) fail(`${flag} takes an integer of ${min}${max === Infinity ? ' or more' : ` to ${max}`}, got ${text}.`);
    return n;
  };
  for (let i = 0; i < args.length; i++) {
    const a = args[i];
    switch (a) {
      case '--tools': opts.tools = args[++i]; break;
      case '--bridge': opts.bridge = args[++i]; break;
      case '--tool-names': opts.toolNames = (args[++i] ?? '').split(',').filter((n) => n !== ''); break;
      case '--timeout-ms': opts.limits.timeoutMs = numberOf(a, args[++i], 100); break;
      case '--max-tool-calls': opts.limits.maxToolCalls = numberOf(a, args[++i], 1); break;
      case '--max-output-bytes': opts.limits.maxOutputBytes = numberOf(a, args[++i], 1); break;
      case '--max-memory-bytes': opts.limits.maxMemoryBytes = numberOf(a, args[++i], 1); break;
      case '--now-ms': opts.nowMs = numberOf(a, args[++i]); break;
      case '--seed': opts.seed = numberOf(a, args[++i], 0, MAX_SEED); break;
      case '--input-file': opts.inputFile = args[++i]; break;
      default:
        if (a.startsWith('--')) fail(`unknown option ${a}.`);
        positional.push(a);
    }
  }
  if (positional.length !== 1) fail('usage: node run-node.mjs <program.js | -> (--tools <fakes.mjs> | --bridge stdio [--tool-names a,b]) [--timeout-ms N] [--max-tool-calls N] [--max-output-bytes N] [--max-memory-bytes N] [--now-ms N] [--seed N]');
  const stdio = opts.bridge === 'stdio';
  if (opts.bridge !== undefined && !stdio) fail(`--bridge takes stdio, got ${opts.bridge}.`);
  if (stdio && positional[0] === '-') fail('with --bridge stdio the program must be a file: stdin is the bridge.');
  if (!stdio && opts.tools === undefined) fail('give --tools <fakes.mjs> or --bridge stdio.');

  let source;
  try {
    source = positional[0] === '-' ? readFileSync(0, 'utf8') : readFileSync(resolve(positional[0]), 'utf8');
  } catch (e) {
    fail(`cannot read the program: ${e.message}`);
  }

  let names;
  let call;
  if (stdio) {
    names = opts.toolNames ?? [];
    call = stdioBridge();
  } else {
    let mod;
    try {
      mod = await import(pathToFileURL(resolve(opts.tools)).href);
    } catch (e) {
      fail(`cannot load the tool fakes: ${e.message}`);
    }
    ({ names, call } = fakeBridge(mod.default ?? {}, mod.hidden ?? []));
  }

  let outcome;
  try {
    const inputJson = opts.inputFile === undefined ? 'null' : readFileSync(opts.inputFile, 'utf8');
    outcome = await run(source, { names, call, limits: opts.limits, nowMs: opts.nowMs, seed: opts.seed, inputJson });
  } catch (e) {
    fail(e.message);
  }
  process.stdout.write(`${JSON.stringify({ type: 'outcome', ...outcome })}\n`, () => process.exit(0));
}

export function checkVersions() {
  const v = process.versions;
  if (!v.node.startsWith(`${NODE_VERSION}.`)) return `node ${NODE_VERSION} is the reference (rule 1.3), this is node ${v.node}.`;
  if (v.icu !== ICU_VERSION || v.tz !== TZ_VERSION) return `the reference has ICU ${ICU_VERSION} and tz ${TZ_VERSION}, this node has ICU ${v.icu} and tz ${v.tz}.`;
  return null;
}

// Tool fakes from a module: { name: (args) => value }.
export function fakeBridge(fakes, hidden = []) {
  const names = Object.keys(fakes).filter((n) => !hidden.includes(n));
  const call = async (name, json) => {
    try {
      const value = await fakes[name](JSON.parse(json));
      const out = JSON.stringify(value);
      return { ok: true, json: out === undefined ? 'null' : out };
    } catch (e) {
      return { ok: false, message: String(e?.message ?? e) };
    }
  };
  return { names, call };
}

function stdioBridge() {
  const rl = createInterface({ input: process.stdin });
  const lines = [];
  let waiter = null;
  let closed = false;
  rl.on('line', (line) => {
    if (waiter) {
      const w = waiter;
      waiter = null;
      w(line);
    } else lines.push(line);
  });
  rl.on('close', () => {
    closed = true;
    if (waiter) waiter(null);
  });
  const next = () => (lines.length ? Promise.resolve(lines.shift()) : closed ? Promise.resolve(null) : new Promise((r) => { waiter = r; }));
  return async (name, json) => {
    process.stdout.write(`{"type":"call","name":${JSON.stringify(name)},"arguments":${json}}\n`);
    const line = await next();
    if (line === null) return { abort: true };
    const answer = JSON.parse(line);
    if (answer.abort) return { abort: true };
    if (answer.ok) return { ok: true, json: String(answer.json) };
    return { ok: false, message: String(answer.message) };
  };
}

// ---------------------------------------------------------------------------------------------
// Host side: the tool queue, the journal, the logs, the caps and the deadline.

/**
 * Run one program. Resolves with the outcome. Rejects only for a harness fault.
 *
 * @param {string} source
 * @param {{ names?: string[], call: (name: string, json: string) => Promise<{ok: true, json: string} | {ok: false, message: string} | {abort: true}>,
 *           limits?: object, nowMs?: number, seed?: number }} options
 */
export function run(source, { names = [], call, limits = {}, nowMs, seed, inputJson = 'null' } = {}) {
  limits = { ...DEFAULT_LIMITS, ...limits };
  const inputs = {
    nowMs: nowMs ?? Date.now(),
    seed: seed ?? 1 + Math.floor(Math.random() * MAX_SEED),
  };
  if (!Number.isInteger(inputs.seed) || inputs.seed < 0 || inputs.seed > MAX_SEED) throw new Error(`seed must be 0 to ${MAX_SEED}.`);

  return new Promise((resolveRun, rejectRun) => {
    const logs = [];
    const journal = [];
    const queue = [];
    let outputBytes = 0;
    let startedAt = null;
    let timer = null;
    let deadlinePassed = false;
    let inFlight = false;
    let outcome = null;
    let finished = false;

    const w = new Worker(SELF, {
      workerData: { source, names, limits, inputs, inputJson },
      execArgv: ['--experimental-vm-modules', '--no-warnings'],
      resourceLimits: { maxOldGenerationSizeMb: Math.max(8, Math.ceil(limits.maxMemoryBytes / 1048576)), stackSizeMb: 4 },
    });

    const failure = (type, text) => ({ ok: false, json: null, noValue: false, error: { type, message: cut(text), line: null, column: null } });

    const settle = (result) => {
      if (finished) return;
      finished = true;
      clearTimeout(timer);
      w.terminate().catch(() => {});
      const durationMs = startedAt === null ? 0 : Math.round((performance.now() - startedAt) * 1000) / 1000;
      resolveRun({ ...result, logs, toolCalls: journal.length, journal, inputs, durationMs });
    };

    const maybeSettle = () => {
      if (outcome !== null && !inFlight && queue.length === 0) settle(outcome);
    };

    // Decide the outcome. The program stops now; a call in flight finishes first.
    const end = (result, flush = false) => {
      if (outcome !== null || finished) return;
      outcome = result;
      w.terminate().catch(() => {});
      if (!flush) queue.length = 0;
      pump();
    };

    const pump = async () => {
      if (inFlight || finished) return;
      if (queue.length === 0) return maybeSettle();
      if (deadlinePassed) {
        // Rule 8.3: no tool call starts after the deadline.
        queue.length = 0;
        if (outcome === null) outcome = failure('limit', message('limitTime', { n: limits.timeoutMs }));
        return maybeSettle();
      }
      const entry = queue.shift();
      const record = { name: entry.name, arguments: JSON.parse(entry.json) };
      journal.push(record);
      inFlight = true;
      let answer;
      try {
        answer = await call(entry.name, entry.json);
      } catch (e) {
        inFlight = false;
        finished = true;
        clearTimeout(timer);
        w.terminate().catch(() => {});
        rejectRun(e);
        return;
      }
      inFlight = false;
      if (answer.abort) {
        outcome = { ...failure('runtime', 'The run was stopped.'), aborted: true };
        queue.length = 0;
        return settle(outcome);
      }
      if (answer.ok) record.result = JSON.parse(answer.json);
      else record.error = answer.message;
      if (outcome === null && deadlinePassed) end(failure('limit', message('limitTime', { n: limits.timeoutMs })));
      else if (outcome === null && answer.ok && depthOf(answer.json) > PROFILE.maxDepth) end(failure('limit', message('limitDepth')));
      else if (outcome === null) w.postMessage({ kind: 'result', id: entry.id, ok: answer.ok, json: answer.json, message: answer.message });
      pump();
    };

    w.on('message', (m) => {
      if (finished) return;
      switch (m.kind) {
        case 'started':
          startedAt = performance.now();
          timer = setTimeout(() => {
            deadlinePassed = true;
            if (outcome === null && !inFlight) end(failure('limit', message('limitTime', { n: limits.timeoutMs })));
          }, limits.timeoutMs);
          break;
        case 'log': {
          if (outcome !== null) break;
          const bytes = Buffer.byteLength(m.line) + 1;
          if (outputBytes + bytes > limits.maxOutputBytes) end(failure('limit', message('limitOutput', { n: limits.maxOutputBytes })));
          else {
            outputBytes += bytes;
            logs.push(m.line);
          }
          break;
        }
        case 'call':
          if (outcome !== null) break;
          queue.push(m);
          pump();
          break;
        case 'cap':
          // Rule 8.4: call maxToolCalls + 1 was made. Send the queued calls, then end.
          end(failure('limit', message('limitToolCalls', { n: limits.maxToolCalls })), true);
          break;
        case 'end':
          end({ ok: false, json: null, noValue: false, error: m.error });
          break;
        case 'done':
          if (outcome !== null) break;
          if (m.ok && outputBytes + Buffer.byteLength(m.json) > limits.maxOutputBytes) end(failure('limit', message('limitOutput', { n: limits.maxOutputBytes })));
          else end({ ok: m.ok, json: m.ok ? m.json : null, noValue: m.ok ? m.noValue : false, error: m.ok ? null : m.error });
          break;
        case 'fault':
          finished = true;
          clearTimeout(timer);
          w.terminate().catch(() => {});
          rejectRun(new Error(m.message));
          break;
      }
    });
    w.on('error', (e) => {
      if (finished || outcome !== null) return;
      if (e?.code === 'ERR_WORKER_OUT_OF_MEMORY') end(failure('limit', message('limitMemory', { n: limits.maxMemoryBytes })));
      else {
        finished = true;
        clearTimeout(timer);
        rejectRun(e);
      }
    });
    w.on('exit', () => {
      if (finished || outcome !== null) return;
      finished = true;
      clearTimeout(timer);
      rejectRun(new Error('the engine thread exited without an outcome.'));
    });
  });
}

// ---------------------------------------------------------------------------------------------
// Helpers shared by both threads

// The deepest nesting of [ and { in a JSON text.
export function depthOf(json) {
  let depth = 0;
  let max = 0;
  let inString = false;
  for (let i = 0; i < json.length; i++) {
    const c = json.charCodeAt(i);
    if (inString) {
      if (c === 92) i++;
      else if (c === 34) inString = false;
      continue;
    }
    if (c === 34) inString = true;
    else if (c === 91 || c === 123) {
      if (++depth > max) max = depth;
    } else if (c === 93 || c === 125) depth--;
  }
  return max;
}

// Rule 5.6: JSON.stringify writes a lone surrogate as an escape. It becomes U+FFFD.
export function fixSurrogates(json) {
  return json.includes('\\ud') ? json.replace(/(?<=(?:^|[^\\])(?:\\\\)*)\\ud[89a-f][0-9a-f]{2}/g, '�') : json;
}

// Rule 7.8: at most 4096 bytes, cut on a UTF-8 character boundary. Rule 5.6 first.
export function cut(text) {
  const bytes = Buffer.from(String(text).toWellFormed(), 'utf8');
  if (bytes.length <= MAX_MESSAGE_BYTES) return bytes.toString('utf8');
  let end = MAX_MESSAGE_BYTES;
  while (end > 0 && (bytes[end] & 0xc0) === 0x80) end--;
  return bytes.subarray(0, end).toString('utf8');
}

// Rule 13.7.
export function acceptsDateText(text) {
  return Object.values(PROFILE.datePatterns).some((p) => new RegExp(p).test(text));
}

// Rule 3.4. Returns { form: 1 } or { form: 2, body } where body is the source with the removed
// `;` and parentheses blanked, so that lines and columns stay.
export function detectForm(source) {
  const one = { form: 1 };
  let tokens;
  try {
    tokens = [...acorn.tokenizer(source, { ecmaVersion: 'latest', allowReturnOutsideFunction: true, allowAwaitOutsideFunction: true })];
  } catch {
    return one;
  }
  const tt = acorn.tokTypes;
  let first = 0;
  let last = tokens.length - 1;
  const blanks = [];
  if (last < 0) return one;
  if (tokens[last].type === tt.semi) {
    blanks.push(tokens[last]);
    last--;
  }
  if (last > first && tokens[first].type === tt.parenL && tokens[last].type === tt.parenR) {
    let depth = 0;
    let wraps = true;
    for (let i = first; i <= last; i++) {
      if (tokens[i].type === tt.parenL) depth++;
      else if (tokens[i].type === tt.parenR && --depth === 0 && i !== last) {
        wraps = false;
        break;
      }
    }
    if (wraps) {
      blanks.push(tokens[first], tokens[last]);
      first++;
      last--;
    }
  }
  if (last < first) return one;
  let node;
  try {
    node = acorn.parseExpressionAt(source, tokens[first].start, { ecmaVersion: 'latest' });
  } catch {
    return one;
  }
  if (node.end !== tokens[last].end) return one;
  const isForm2 = (node.type === 'ArrowFunctionExpression' || node.type === 'FunctionExpression')
    && node.async && !node.generator && !node.id && node.params.length === 0;
  if (!isForm2) return one;
  let body = source;
  for (const t of blanks) body = body.slice(0, t.start) + ' '.repeat(t.end - t.start) + body.slice(t.end);
  return { form: 2, body };
}

// Rule 3.8: does a source that does not parse use an import or export declaration, or import.meta?
// `import` or `export` as a property name (`{ import: 1 }`, `o.export`, `{ import() {} }`) is not
// module syntax, and neither is `import(` (a dynamic import parses in a script).
function usesModuleSyntax(source) {
  const tt = acorn.tokTypes;
  const tokens = [];
  try {
    for (const t of acorn.tokenizer(source, { ecmaVersion: 'latest', sourceType: 'module', allowReturnOutsideFunction: true, allowAwaitOutsideFunction: true })) tokens.push(t);
  } catch {
    // The tokens before the fault still count.
  }
  const afterImport = [tt.name, tt.string, tt.braceL, tt.star, tt.dot];
  const afterExport = [tt.name, tt.braceL, tt.star, tt._default, tt._var, tt._const, tt._function, tt._class];
  for (let i = 0; i < tokens.length; i++) {
    const t = tokens[i];
    if (t.type !== tt._import && t.type !== tt._export) continue;
    const previous = tokens[i - 1];
    if (previous !== undefined && (previous.type === tt.dot || previous.type === tt.questionDot)) continue;
    const next = tokens[i + 1];
    if (next === undefined) continue;
    if ((t.type === tt._import ? afterImport : afterExport).includes(next.type)) return t.type.keyword;
  }
  return null;
}

// ---------------------------------------------------------------------------------------------
// Engine side: the program realm. Runs in a worker thread so that the host can stop it.

// Getters of this realm that read the internal slots of a view of any realm.
const TYPED_PROTO = Object.getPrototypeOf(Uint8Array.prototype);
const getter = (proto, name) => Object.getOwnPropertyDescriptor(proto, name).get;
const TYPED_NAME = getter(TYPED_PROTO, Symbol.toStringTag);
const TYPED_BUFFER = getter(TYPED_PROTO, 'buffer');
const TYPED_OFFSET = getter(TYPED_PROTO, 'byteOffset');
const TYPED_LENGTH = getter(TYPED_PROTO, 'length');
const DATAVIEW_BUFFER = getter(DataView.prototype, 'buffer');
const DATAVIEW_OFFSET = getter(DataView.prototype, 'byteOffset');
const DATAVIEW_LENGTH = getter(DataView.prototype, 'byteLength');

// Rule 13.4: the own property names (string keys) of each built-in of the profile, of its
// prototype, and of each Intl constructor and its prototype, sorted. A global or Intl member
// that is an accessor (absent, or missing on an engine) is skipped. Profile::BUILTIN_MEMBERS
// holds this map for node 26; the harness checks its realm against it before each run.
export const MEMBERS = `(function () {
  const out = {};
  const { getOwnPropertyNames, getOwnPropertyDescriptor } = Object;
  const isObject = (v) => (typeof v === 'object' && v !== null) || typeof v === 'function';
  const valueOf = (owner, key) => {
    const d = getOwnPropertyDescriptor(owner, key);
    return d !== undefined && 'value' in d && isObject(d.value) ? d.value : undefined;
  };
  const add = (path, v) => {
    out[path] = getOwnPropertyNames(v).sort();
    const proto = valueOf(v, 'prototype');
    if (proto !== undefined) out[path + '.prototype'] = getOwnPropertyNames(proto).sort();
  };
  for (const name of getOwnPropertyNames(globalThis).sort()) {
    if (name === 'globalThis' || name === 'tools' || name === 'input') continue;
    const v = valueOf(globalThis, name);
    if (v !== undefined) add(name, v);
  }
  const intl = valueOf(globalThis, 'Intl');
  if (intl !== undefined) {
    for (const name of getOwnPropertyNames(intl).sort()) {
      const v = valueOf(intl, name);
      if (typeof v === 'function') add('Intl.' + name, v);
    }
  }
  return out;
})`;

// Captured from the program realm before anything else runs (rule 12.5).
const INTRINSICS = `({
  Promise, Error, TypeError, RangeError, ReferenceError, EvalError, SyntaxError,
  ObjectPrototype: Object.prototype, parse: JSON.parse,
})`;

// Installs the globals of the profile in the program realm. Strict code; every built-in that
// it uses at run time is taken here, before the program runs.
const SETUP = String.raw`(function (host, cfg) {
  'use strict';
  const G = globalThis;
  const { defineProperty, getOwnPropertyDescriptor, getPrototypeOf, freeze, create } = Object;
  const apply = Reflect.apply;
  const construct = Reflect.construct;
  const ownKeys = Reflect.ownKeys;
  const isArray = Array.isArray;
  const promiseThen = Promise.prototype.then;
  const define =(target, name, value) => defineProperty(target, name, { value, writable: true, enumerable: false, configurable: true });
  const rename = (fn, name, length) => {
    defineProperty(fn, 'name', { value: name, configurable: true });
    if (length !== undefined) defineProperty(fn, 'length', { value: length, configurable: true });
    return fn;
  };
  const weakGet = WeakMap.prototype.get;
  const weakSet = WeakMap.prototype.set;

  // Function.prototype.toString gives the node text of a built-in for each function of this
  // harness, so the program never sees harness source (rule 1.5 does not compare this text).
  const FunctionPrototype = Function.prototype;
  const fnToString = FunctionPrototype.toString;
  const nativeNames = new WeakMap();
  const native = (fn, name) => {
    apply(weakSet, nativeNames, [fn, name === undefined ? fn.name : name]);
    return fn;
  };
  const toStringFn = { toString() {
    const name = apply(weakGet, nativeNames, [this]);
    return name === undefined ? apply(fnToString, this, []) : 'function ' + name + '() { [native code] }';
  } }.toString;
  define(FunctionPrototype, 'toString', native(toStringFn));
  const fnText = (fn) => apply(toStringFn, fn, []);

  // Rule 13.5: absent globals. Any access ends the run.
  for (const name of cfg.absent) {
    delete G[name];
    const access = native(function () { return host.absent(name); }, '');
    defineProperty(G, name, { get: access, set: access, enumerable: false, configurable: false });
  }

  // Rule 4.1: a frozen object with a null prototype, one function per definition.
  const tools = create(null);
  for (const name of cfg.names) {
    const fn = native({ [name](...args) { return host.tool(name, args.length, args[0]); } }[name]);
    defineProperty(tools, name, { value: fn, writable: false, enumerable: true, configurable: false });
  }
  freeze(tools);
  defineProperty(G, 'tools', { value: tools, writable: false, enumerable: false, configurable: false });

  // Rule 9.5: one frozen JSON value for this run. Null when the host passed none.
  const deepFreeze = (v) => {
    if (v !== null && typeof v === 'object') {
      for (const key of ownKeys(v)) deepFreeze(v[key]);
      freeze(v);
    }
    return v;
  };
  defineProperty(G, 'input', { value: deepFreeze(JSON.parse(cfg.inputJson == null ? 'null' : cfg.inputJson)), writable: false, enumerable: false, configurable: false });

  // Section 10: five console methods.
  const consoleObject = {
    log(...args) { host.log(args); },
    info(...args) { host.log(args); },
    debug(...args) { host.log(args); },
    warn(...args) { host.log(args); },
    error(...args) { host.log(args); },
  };
  for (const key of ownKeys(consoleObject)) native(consoleObject[key]);
  define(G, 'console', consoleObject);

  // Rule 13.6: code from strings. The global Function stays for instanceof.
  const blocked = (label) => native(rename(function () { return host.codeFromString(label); }, label, 1));
  const FunctionCtor = blocked('Function');
  FunctionCtor.prototype = FunctionPrototype;
  define(FunctionPrototype, 'constructor', FunctionCtor);
  define(G, 'Function', FunctionCtor);
  for (const [sample, label] of [[async function () {}, 'AsyncFunction'], [function* () {}, 'GeneratorFunction'], [async function* () {}, 'AsyncGeneratorFunction']]) {
    const proto = getPrototypeOf(sample);
    const ctor = blocked(label);
    ctor.prototype = proto;
    defineProperty(proto, 'constructor', { value: ctor, writable: false, enumerable: false, configurable: true });
  }

  // Rules 9.1 and 13.7: the pinned clock and the accepted date texts.
  const nowMs = cfg.nowMs;
  const RealDate = Date;
  const DatePrototype = Date.prototype;
  const dateToString = DatePrototype.toString;
  const dateParse = Date.parse;
  // ToPrimitive(value, default), as the Date constructor does it for one argument that is not a Date.
  const toPrimitiveKey = Symbol.toPrimitive;
  const TypeErrorCtor = TypeError;
  const isObject = (v) => (typeof v === 'object' && v !== null) || typeof v === 'function';
  const toPrimitive = (v) => {
    const exotic = v[toPrimitiveKey];
    if (exotic !== undefined && exotic !== null) {
      if (typeof exotic !== 'function') throw new TypeErrorCtor('Symbol.toPrimitive is not a function');
      const r = apply(exotic, v, ['default']);
      if (isObject(r)) throw new TypeErrorCtor('Cannot convert object to primitive value');
      return r;
    }
    const valueOfMethod = v.valueOf;
    if (typeof valueOfMethod === 'function') {
      const r = apply(valueOfMethod, v, []);
      if (!isObject(r)) return r;
    }
    const toStringMethod = v.toString;
    if (typeof toStringMethod === 'function') {
      const r = apply(toStringMethod, v, []);
      if (!isObject(r)) return r;
    }
    throw new TypeErrorCtor('Cannot convert object to primitive value');
  };
  const PinnedDate = function Date(...args) {
    if (new.target === undefined) return apply(dateToString, construct(RealDate, [nowMs]), []);
    if (args.length === 0) return construct(RealDate, [nowMs], new.target);
    if (args.length === 1) {
      let value = args[0];
      // Rule 13.7: a value that is not a Date is turned into a primitive once; a string is a date text.
      if (isObject(value) && !host.isDate(value)) value = toPrimitive(value);
      if (typeof value === 'string') host.dateText(value);
      return construct(RealDate, [value], new.target);
    }
    return construct(RealDate, args, new.target);
  };
  native(rename(PinnedDate, 'Date', 7));
  PinnedDate.prototype = DatePrototype;
  define(DatePrototype, 'constructor', PinnedDate);
  define(PinnedDate, 'now', native({ now() { return nowMs; } }.now));
  define(PinnedDate, 'parse', native({ parse(text) { const s = ${'`${text}`'}; host.dateText(s); return dateParse(s); } }.parse));
  define(PinnedDate, 'UTC', RealDate.UTC);
  define(G, 'Date', PinnedDate);

  // Rule 13.4: Date.prototype.toTemporalInstant reaches Temporal, an absent global (rule 13.5).
  // It is an accessor, as for a member that an engine lacks: any access ends the run.
  const temporal = native(function () { return host.absent('Temporal'); }, '');
  defineProperty(DatePrototype, 'toTemporalInstant', { get: temporal, set: temporal, enumerable: false, configurable: true });

  // Rule 9.2: xorshift32.
  let state = (cfg.seed >>> 0) || 0x2545F491;
  define(Math, 'random', native({ random() {
    state ^= state << 13; state >>>= 0;
    state ^= state >>> 17;
    state ^= state << 5; state >>>= 0;
    return state / 4294967296;
  } }.random));

  // Rule 13.9: locales.
  const checkLocale = (proto, name, index) => {
    const original = proto[name];
    const fn = { [name](...args) { host.locales(args[index]); return apply(original, this, args); } }[name];
    native(rename(fn, name, original.length));
    define(proto, name, fn);
  };
  checkLocale(DatePrototype, 'toLocaleString', 0);
  checkLocale(DatePrototype, 'toLocaleDateString', 0);
  checkLocale(DatePrototype, 'toLocaleTimeString', 0);
  checkLocale(Number.prototype, 'toLocaleString', 0);
  checkLocale(BigInt.prototype, 'toLocaleString', 0);
  checkLocale(String.prototype, 'localeCompare', 1);
  checkLocale(String.prototype, 'toLocaleUpperCase', 0);
  checkLocale(String.prototype, 'toLocaleLowerCase', 0);
  for (const name of ['DateTimeFormat', 'NumberFormat', 'Collator', 'PluralRules', 'RelativeTimeFormat', 'ListFormat', 'Segmenter', 'DisplayNames', 'DurationFormat']) {
    const Original = Intl[name];
    if (typeof Original !== 'function') continue;
    const Wrapper = function (...args) {
      host.locales(args[0]);
      return new.target === undefined ? apply(Original, this, args) : construct(Original, args, new.target);
    };
    native(rename(Wrapper, name, Original.length));
    Wrapper.prototype = Original.prototype;
    define(Original.prototype, 'constructor', Wrapper);
    for (const key of ownKeys(Original)) {
      if (key === 'prototype' || key === 'name' || key === 'length') continue;
      defineProperty(Wrapper, key, getOwnPropertyDescriptor(Original, key));
    }
    // supportedLocalesOf answers from the ICU data of the engine: it checks its locales too.
    const supported = Original.supportedLocalesOf;
    if (typeof supported === 'function') {
      const checked = { supportedLocalesOf(...args) { host.locales(args[0]); return apply(supported, this, args); } }.supportedLocalesOf;
      define(Wrapper, 'supportedLocalesOf', native(rename(checked, 'supportedLocalesOf', supported.length)));
    }
    define(Intl, name, Wrapper);
  }

  // Rule 9.1: format() and formatToParts() with no date use the pinned clock.
  const DTFPrototype = Intl.DateTimeFormat.prototype;
  const formatGetter = getOwnPropertyDescriptor(DTFPrototype, 'format').get;
  const formatToParts = DTFPrototype.formatToParts;
  const formats = new WeakMap();
  const getFormat = native(rename(function () {
    const known = apply(weakGet, formats, [this]);
    if (known !== undefined) return known;
    const bound = apply(formatGetter, this, []);
    const format = native((date) => bound(date === undefined ? nowMs : date), '');
    apply(weakSet, formats, [this, format]);
    return format;
  }, 'get format'));
  defineProperty(DTFPrototype, 'format', { get: getFormat, set: undefined, enumerable: false, configurable: true });
  define(DTFPrototype, 'formatToParts', native({ formatToParts(date) { return apply(formatToParts, this, [date === undefined ? nowMs : date]); } }.formatToParts));

  // structuredClone, as node's for the kinds a program has.
  const MapCtor = Map;
  const SetCtor = Set;
  const ArrayCtor = Array;
  const mapGet = Map.prototype.get;
  const mapSet = Map.prototype.set;
  const mapEntries = Map.prototype.entries;
  const setValues = Set.prototype.values;
  const setAdd = Set.prototype.add;
  const mapNext = getPrototypeOf(new Map().entries()).next;
  const setNext = getPrototypeOf(new Set().values()).next;
  const RegExpCtor = RegExp;
  const sourceGetter = getOwnPropertyDescriptor(RegExp.prototype, 'source').get;
  const flagsGetter = getOwnPropertyDescriptor(RegExp.prototype, 'flags').get;
  const getTime = DatePrototype.getTime;
  const valueOf = { Boolean: Boolean.prototype.valueOf, Number: Number.prototype.valueOf, String: String.prototype.valueOf, BigInt: BigInt.prototype.valueOf };
  const ObjectCtor = Object;
  const bufferSlice = ArrayBuffer.prototype.slice;
  const Views = { Int8Array, Uint8Array, Uint8ClampedArray, Int16Array, Uint16Array, Int32Array, Uint32Array, Float16Array, Float32Array, Float64Array, BigInt64Array, BigUint64Array, DataView };
  const ErrorCtors = { Error, EvalError, RangeError, ReferenceError, SyntaxError, TypeError, URIError };
  const ErrorBase = Error;
  const keysOf = Object.keys;
  const hasOwn = Object.hasOwn;
  const cloneFailure = (value) => {
    const e = new ErrorBase(host.describe(value) + ' could not be cloned.');
    defineProperty(e, 'name', { value: 'DataCloneError', writable: true, enumerable: false, configurable: true });
    // node throws a DOMException with code 25 (DATA_CLONE_ERR).
    defineProperty(e, 'code', { value: 25, writable: true, enumerable: false, configurable: true });
    throw e;
  };
  const cloneInto = (target, value, memo) => {
    const keys = keysOf(value);
    for (let i = 0; i < keys.length; i++) {
      defineProperty(target, keys[i], { value: clone(value[keys[i]], memo), writable: true, enumerable: true, configurable: true });
    }
    return target;
  };
  const clone = (value, memo) => {
    if (typeof value === 'symbol' || typeof value === 'function') return cloneFailure(value);
    if (typeof value !== 'object' || value === null) return value;
    const seen = apply(mapGet, memo, [value]);
    if (seen !== undefined) return seen;
    const kind = host.cloneKind(value);
    let copy;
    switch (kind) {
      case 'Date': copy = construct(RealDate, [apply(getTime, value, [])]); break;
      case 'RegExp': copy = new RegExpCtor(apply(sourceGetter, value, []), apply(flagsGetter, value, [])); break;
      case 'Boolean': case 'Number': case 'String': case 'BigInt': copy = ObjectCtor(apply(valueOf[kind], value, [])); break;
      case 'Map': {
        copy = new MapCtor();
        apply(mapSet, memo, [value, copy]);
        const it = apply(mapEntries, value, []);
        for (;;) {
          const step = apply(mapNext, it, []);
          if (step.done) break;
          apply(mapSet, copy, [clone(step.value[0], memo), clone(step.value[1], memo)]);
        }
        return copy;
      }
      case 'Set': {
        copy = new SetCtor();
        apply(mapSet, memo, [value, copy]);
        const it = apply(setValues, value, []);
        for (;;) {
          const step = apply(setNext, it, []);
          if (step.done) break;
          apply(setAdd, copy, [clone(step.value, memo)]);
        }
        return copy;
      }
      case 'Array':
        copy = new ArrayCtor(value.length);
        apply(mapSet, memo, [value, copy]);
        return cloneInto(copy, value, memo);
      case 'Error': {
        const name = value.name;
        const Ctor = typeof name === 'string' && hasOwn(ErrorCtors, name) ? ErrorCtors[name] : ErrorBase;
        const text = value.message;
        copy = typeof text === 'string' ? new Ctor(text) : new Ctor();
        defineProperty(copy, 'stack', { value: value.stack, writable: true, enumerable: false, configurable: true });
        apply(mapSet, memo, [value, copy]);
        // node copies an own data property 'cause', not a getter and not an inherited one.
        const cause = getOwnPropertyDescriptor(value, 'cause');
        if (cause !== undefined && hasOwn(cause, 'value')) {
          defineProperty(copy, 'cause', { value: clone(cause.value, memo), writable: true, enumerable: false, configurable: true });
        }
        return copy;
      }
      case 'ArrayBuffer': copy = apply(bufferSlice, value, [0]); break;
      case 'View': {
        const view = host.viewInfo(value);
        const buffer = clone(view.buffer, memo);
        copy = new Views[view.name](buffer, view.byteOffset, view.length);
        break;
      }
      case 'Object':
        copy = {};
        apply(mapSet, memo, [value, copy]);
        return cloneInto(copy, value, memo);
      default:
        return cloneFailure(value);
    }
    apply(mapSet, memo, [value, copy]);
    return copy;
  };
  define(G, 'structuredClone', native({ structuredClone(value) { return clone(value, new MapCtor()); } }.structuredClone));

  // The start of a run (rule 12.5). The harness reads the program promise with its own then().
  // await would read Promise.prototype.constructor and call a then() that the program replaced;
  // an own constructor of undefined makes then() use the intrinsic Promise.
  const start = function (fn, form2) {
    let p;
    try {
      const program = form2 ? fn() : fn;
      p = program();
    } catch (e) {
      host.settled(false, e);
      return;
    }
    defineProperty(p, 'constructor', { value: undefined, writable: false, enumerable: false, configurable: false });
    apply(promiseThen, p, [(v) => host.settled(true, v), (e) => host.settled(false, e)]);
  };
  return { start, fnText };
})`;

async function worker() {
  const { source, names, limits, inputs, inputJson } = workerData;
  const post = (m) => parentPort.postMessage(m);
  try {
    runEngine(source, names, limits, inputs, post, inputJson);
  } catch (e) {
    post({ kind: 'fault', message: `harness fault: ${e?.stack ?? e}` });
  }
}

function runEngine(source, names, limits, inputs, post, inputJson = 'null') {
  let ended = false;
  const endRun = (type, text, line = null, column = null) => {
    if (ended) return;
    ended = true;
    post({ kind: 'end', error: { type, message: cut(text), line, column } });
  };

  // Rule 6.5: promises that are rejected and have no handler.
  const unhandled = new Map();
  process.on('unhandledRejection', (reason, promise) => {
    unhandled.set(promise, reason);
    scheduleCheck();
  });
  process.on('rejectionHandled', (promise) => unhandled.delete(promise));

  // Source form and syntax (rules 3.2 to 3.5, 3.8).
  const shape = detectForm(source);
  const text = shape.form === 2
    ? `'use strict';(function () { return (\n${shape.body}\n); })`
    : `'use strict';(async function () {\n${source}\n})`;
  let gate = null;
  if (shape.form === 1) {
    try {
      // The source must be a function body on its own: no `})` that leaves the wrapper.
      const AsyncFunction = (async function () {}).constructor;
      new AsyncFunction(`'use strict';\n${source}`);
    } catch (e) {
      gate = e;
    }
  }
  const onImport = () => {
    endRun('unsupported', message('module', { what: 'import()' }));
    return new Promise(() => {});
  };
  let script;
  let syntax = gate;
  try {
    script = new vm.Script(text, { filename: 'program.js', lineOffset: -1, importModuleDynamically: onImport });
  } catch (e) {
    syntax = e;
  }
  if (syntax !== null) {
    const keyword = usesModuleSyntax(source);
    if (keyword !== null) return endRun('unsupported', message('module', { what: keyword }));
    const lines = String(syntax.stack ?? '').split('\n');
    const at = /^program\.js:(\d+)$/.exec(lines[0] ?? '');
    const caret = at ? (lines[2] ?? '').indexOf('^') : -1;
    let line = at && Number(at[1]) > 0 ? Number(at[1]) : null;
    let column = caret >= 0 ? caret + 1 : null;
    // Rule 3.7: an error at the end of the input (V8 reports the closing line of the wrapper)
    // is at the end of the last line of the source.
    const sourceLines = source.split(/\r\n|[\n\r\u2028\u2029]/);
    if (line !== null && line > sourceLines.length) {
      line = sourceLines.length;
      column = sourceLines[sourceLines.length - 1].length + 1;
    }
    return endRun('syntax', `SyntaxError: ${syntax.message}`, line, column);
  }

  const ctx = vm.createContext(vm.constants.DONT_CONTEXTIFY, { name: 'program', codeGeneration: { strings: false, wasm: false } });
  const I = vm.runInContext(INTRINSICS, ctx);

  // Errors of this realm never reach the program: they become errors of the program realm.
  const toRealm = (e) => {
    if (e instanceof Error) {
      const Ctor = I[e.name] ?? I.Error;
      return new Ctor(e.message);
    }
    return e;
  };
  const hostFn = (fn) => (...args) => {
    try {
      return fn(...args);
    } catch (e) {
      throw toRealm(e);
    }
  };
  const never = () => new I.Promise(() => {});

  // Rule 7.6.
  const errorText = (e) => {
    try {
      if (Error.isError(e)) {
        const n = String(e.name);
        const m = String(e.message);
        return m === '' ? n : n === '' ? m : `${n}: ${m}`;
      }
    } catch {
      // A name or message that throws: use the text of another value.
    }
    let json;
    try {
      json = JSON.stringify(e);
    } catch {
      json = undefined;
    }
    return `Uncaught ${json === undefined ? safeString(e) : fixSurrogates(json)}`;
  };
  const safeString = (v) => {
    try {
      return String(v);
    } catch {
      return Object.prototype.toString.call(v);
    }
  };
  const STACK_OVERFLOW = 'Maximum call stack size exceeded';
  const ENGINE_LIMITS = [STACK_OVERFLOW, 'Invalid string length', 'Invalid array length'];
  const isEngineLimit = (e) => {
    try {
      return Error.isError(e) && e.name === 'RangeError' && ENGINE_LIMITS.includes(e.message);
    } catch {
      return false;
    }
  };
  const position = (e) => {
    try {
      const m = Error.isError(e) ? /program\.js:(\d+):(\d+)/.exec(String(e.stack)) : null;
      return m && Number(m[1]) > 0 ? [Number(m[1]), Number(m[2])] : [null, null];
    } catch {
      return [null, null];
    }
  };
  const toolErrors = new WeakMap();
  const programError = (e, prefix = '') => {
    if (typeof e === 'object' && e !== null && toolErrors.has(e)) return { type: 'tool', message: cut(prefix + toolErrors.get(e)), line: null, column: null };
    if (isEngineLimit(e)) return { type: 'limit', message: cut(message('limitEngine', { text: errorText(e) })), line: null, column: null };
    const [line, column] = prefix === '' ? position(e) : [null, null];
    return { type: 'runtime', message: cut(prefix + errorText(e)), line, column };
  };

  // Section 10.
  const logPart = (v) => {
    switch (typeof v) {
      case 'string': return v;
      case 'number': case 'boolean': case 'bigint': case 'symbol': return String(v);
      case 'undefined': return 'undefined';
      case 'function': return '[Function]';
    }
    if (Error.isError(v)) return errorText(v);
    let json;
    try {
      json = JSON.stringify(v);
    } catch {
      json = undefined;
    }
    if (ended) return null;
    if (json === undefined) return safeString(v);
    if (depthOf(json) > PROFILE.maxDepth) {
      endRun('limit', message('limitDepth'));
      return null;
    }
    return fixSurrogates(json);
  };

  // Rule 4.3.
  const kindOf = (v) => {
    if (v === null) return 'null';
    if (Array.isArray(v)) return 'array';
    if (typeof v !== 'object' && typeof v !== 'function') return typeof v;
    try {
      const c = v.constructor;
      if (typeof c === 'function' && typeof c.name === 'string' && c.name !== '') return c.name;
    } catch {
      // A constructor that throws: object.
    }
    return 'object';
  };
  const jsonKind = (json) => {
    if (json === undefined) return 'undefined';
    if (json === 'null') return 'null';
    if (json[0] === '[') return 'array';
    if (json[0] === '"') return 'string';
    if (json === 'true' || json === 'false') return 'boolean';
    return 'number';
  };
  const isPlain = (v) => {
    if (typeof v !== 'object' || v === null || Array.isArray(v)) return false;
    const proto = Object.getPrototypeOf(v);
    return proto === null || proto === I.ObjectPrototype;
  };

  let calls = 0;
  let serializing = false;
  let outstanding = 0;
  let nextId = 0;
  const pending = new Map();
  let top = { state: 'pending', value: undefined };

  const host = {
    names,
    tool: hostFn((name, count, arg) => {
      if (ended || serializing) return never();
      if (count > 0 && arg !== undefined && !isPlain(arg)) throw new I.TypeError(message('arguments', { name, kind: kindOf(arg) }));
      let json = '{}';
      if (count > 0 && arg !== undefined) {
        try {
          json = JSON.stringify(arg);
        } catch (e) {
          if (ended) return never();
          if (e instanceof RangeError) {
            endRun('limit', message('limitDepth'));
            return never();
          }
          throw e;
        }
        if (ended) return never();
        // Rule 4.3: JSON.stringify of the argument (a toJSON method) must give a JSON object.
        if (json === undefined || json[0] !== '{') throw new I.TypeError(message('arguments', { name, kind: jsonKind(json) }));
        if (depthOf(json) > PROFILE.maxDepth) {
          endRun('limit', message('limitDepth'));
          return never();
        }
        json = fixSurrogates(json);
      }
      if (calls >= limits.maxToolCalls) {
        ended = true;
        post({ kind: 'cap' });
        return never();
      }
      calls++;
      outstanding++;
      const id = ++nextId;
      post({ kind: 'call', id, name, json });
      return new I.Promise((resolveCall, rejectCall) => pending.set(id, { resolveCall, rejectCall }));
    }),
    log: hostFn((args) => {
      if (ended) return undefined;
      const parts = [];
      for (let i = 0; i < args.length; i++) {
        let part;
        try {
          part = logPart(args[i]);
        } catch {
          part = ended ? null : '[object Object]';
        }
        if (part === null) return undefined;
        parts.push(part);
      }
      if (!ended) post({ kind: 'log', line: parts.join(' ').toWellFormed() });
      return undefined;
    }),
    absent: hostFn((name) => {
      const advice = PROFILE.absentAdvice[name];
      const text = message('absent', { name }) + (advice ? ` ${advice}` : '');
      endRun('unsupported', text);
      throw new I.ReferenceError(text);
    }),
    codeFromString: hostFn((what) => {
      const text = message('codeFromString', { what });
      endRun('unsupported', text);
      throw new I.EvalError(text);
    }),
    dateText: hostFn((text) => {
      if (acceptsDateText(text)) return;
      const shown = Array.from(text).slice(0, 40).join('');
      const out = message('date', { text: shown });
      endRun('unsupported', out);
      throw new I.RangeError(out);
    }),
    locales: hostFn((locales) => {
      if (locales === undefined) return;
      const list = Array.isArray(locales) ? locales : [locales];
      for (let i = 0; i < list.length; i++) {
        const item = list[i];
        if (typeof item !== 'string' && (typeof item !== 'object' || item === null)) continue; // the API throws its own TypeError
        const tag = String(item);
        if (!PROFILE.locales.some((l) => l.toLowerCase() === tag.toLowerCase())) {
          const out = message('locale', { locale: tag });
          endRun('unsupported', out);
          throw new I.RangeError(out);
        }
      }
    }),
    isDate: hostFn((v) => utilTypes.isDate(v)),
    cloneKind: hostFn((v) => {
      const t = utilTypes;
      if (t.isProxy(v)) return 'Other';
      if (t.isDate(v)) return 'Date';
      if (t.isRegExp(v)) return 'RegExp';
      if (t.isMap(v)) return 'Map';
      if (t.isSet(v)) return 'Set';
      if (t.isBooleanObject(v)) return 'Boolean';
      if (t.isNumberObject(v)) return 'Number';
      if (t.isStringObject(v)) return 'String';
      if (t.isBigIntObject(v)) return 'BigInt';
      if (t.isNativeError(v)) return 'Error';
      if (Array.isArray(v)) return 'Array';
      if (t.isArrayBuffer(v)) return 'ArrayBuffer';
      if (t.isArrayBufferView(v)) return 'View';
      if (t.isPromise(v) || t.isWeakMap(v) || t.isWeakSet(v) || t.isSymbolObject(v) || t.isSharedArrayBuffer(v)) return 'Other';
      if (Object.prototype.toString.call(v) === '[object WeakRef]' || Object.prototype.toString.call(v) === '[object FinalizationRegistry]') return 'Other';
      return 'Object';
    }),
    viewInfo: hostFn((v) => {
      if (utilTypes.isDataView(v)) {
        return { name: 'DataView', buffer: DATAVIEW_BUFFER.call(v), byteOffset: DATAVIEW_OFFSET.call(v), length: DATAVIEW_LENGTH.call(v) };
      }
      return { name: TYPED_NAME.call(v), buffer: TYPED_BUFFER.call(v), byteOffset: TYPED_OFFSET.call(v), length: TYPED_LENGTH.call(v) };
    }),
    describe: hostFn((v) => {
      if (typeof v === 'function') return realm.fnText(v);
      if (typeof v === 'symbol') return v.toString();
      let name = 'Object';
      try {
        const c = Object.getPrototypeOf(v)?.constructor;
        if (typeof c === 'function' && typeof c.name === 'string' && c.name !== '') name = c.name;
      } catch {
        // keep Object
      }
      return `#<${name}>`;
    }),
    settled: hostFn((ok, value) => {
      top = { state: ok ? 'fulfilled' : 'rejected', value };
      scheduleCheck();
    }),
  };

  let checkScheduled = false;
  const scheduleCheck = () => {
    if (checkScheduled) return;
    checkScheduled = true;
    setImmediate(check);
  };

  // Rule 6.1: the job queue is empty here (a macrotask). The run ends when no call is in flight.
  function check() {
    checkScheduled = false;
    if (ended || outstanding > 0) return;
    const done = (m) => post({ kind: 'done', ...m });
    const fail = (error) => {
      ended = true;
      done({ ok: false, error });
    };
    // The run has ended before the error text is read (rule 7.6 getters keep no log line).
    if (top.state !== 'fulfilled' || unhandled.size > 0 || top.value === undefined) ended = true;
    if (top.state === 'rejected') return fail(programError(top.value));
    if (unhandled.size > 0) return fail(programError(unhandled.values().next().value, message('unhandled', { text: '' })));
    if (top.state === 'pending') return fail({ type: 'runtime', message: message('neverSettled'), line: null, column: null });
    if (top.value === undefined) return done({ ok: true, json: 'null', noValue: true });
    // Rule 6.3: code that runs during this serialization (toJSON) is part of the program. Its log
    // lines count, and an unsupported or limit error ends the run (rule 7.3). A tool call is not
    // sent and not counted; it returns a promise that never settles.
    let json;
    let thrown = null;
    serializing = true;
    try {
      json = JSON.stringify(top.value);
    } catch (e) {
      thrown = { e };
    }
    serializing = false;
    if (ended) return; // toJSON ended the run (endRun posted the error)
    if (thrown !== null) {
      const e = thrown.e;
      // Rule 7.4: a stack overflow, also from a toJSON of the program realm, is limit. A stack
      // overflow of this realm's JSON.stringify comes from a value that nests too deep (rule 5.5).
      if (isEngineLimit(e)) return fail(e instanceof RangeError && e.message === STACK_OVERFLOW ? { type: 'limit', message: message('limitDepth'), line: null, column: null } : programError(e));
      return fail({ type: 'runtime', message: cut(`${message('notJson')} ${errorText(e)}`), line: null, column: null });
    }
    if (json === undefined) return fail({ type: 'runtime', message: message('notJson'), line: null, column: null });
    if (depthOf(json) > PROFILE.maxDepth) return fail({ type: 'limit', message: message('limitDepth'), line: null, column: null });
    ended = true;
    return done({ ok: true, json: fixSurrogates(json), noValue: false });
  }

  parentPort.on('message', (m) => {
    if (m.kind !== 'result') return;
    const p = pending.get(m.id);
    pending.delete(m.id);
    outstanding--;
    if (ended || p === undefined) return;
    if (m.ok) p.resolveCall(I.parse(m.json));
    else {
      const e = new I.Error(m.message);
      toolErrors.set(e, m.message);
      p.rejectCall(e);
    }
    scheduleCheck();
  });

  const realm = vm.runInContext(SETUP, ctx)(host, {
    names,
    absent: PROFILE.absentGlobals,
    nowMs: inputs.nowMs,
    seed: inputs.seed,
    inputJson,
  });

  // Rule 13.4: the globals of the realm are the profile list. A different node fails here.
  const own = vm.runInContext('Object.getOwnPropertyNames(globalThis)', ctx);
  const expected = new Set([...PROFILE.globals, ...PROFILE.absentGlobals]);
  const extra = own.filter((n) => !expected.has(n));
  const missing = [...expected].filter((n) => !own.includes(n));
  if (extra.length || missing.length) throw new Error(`the globals differ from Profile::GLOBALS: extra ${extra.join(', ') || 'none'}; missing ${missing.join(', ') || 'none'}.`);
  if (PROFILE.builtinMembers !== undefined) {
    const members = vm.runInContext(MEMBERS, ctx)();
    const differ = [...new Set([...Object.keys(members), ...Object.keys(PROFILE.builtinMembers)])]
      .filter((k) => JSON.stringify(members[k]) !== JSON.stringify(PROFILE.builtinMembers[k]));
    if (differ.length) throw new Error(`the members of the built-ins differ from Profile::BUILTIN_MEMBERS: ${differ.join(', ')}.`);
  }

  // A stack that the program reads shows harness.js for the frames of this file, not a host
  // path. (The program realm has no Error.prepareStackTrace, so node calls this one. A program
  // that sets its own still gets CallSite objects with the file name: rule 1.5 does not compare
  // values read from a stack.)
  const harnessUrl = SELF.href;
  const errorToString = Error.prototype.toString;
  Error.prepareStackTrace = (error, trace) => {
    let head;
    try {
      head = errorToString.call(error);
    } catch {
      head = 'Error';
    }
    return trace.length === 0 ? head : `${head}\n    at ${trace.map((c) => String(c).split(harnessUrl).join('harness.js')).join('\n    at ')}`;
  };

  const fn = script.runInContext(ctx);
  post({ kind: 'started' });
  realm.start(fn, shape.form === 2);
  scheduleCheck();
}

// Entry point, after every declaration of this module.
if (isMainThread) {
  if (import.meta.main) cli();
} else {
  worker();
}

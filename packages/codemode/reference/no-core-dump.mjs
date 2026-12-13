// Turns core dumps off for this node process (README.md, "No core dumps").
//
// A core is a copy of the process memory, and this memory holds tool results. V8 aborts the
// whole process on some full heaps (for example `new Array(1e8).fill(0)` in the engine thread),
// and an abort writes a core. On Linux this sets PR_SET_DUMPABLE to 0 through node:ffi, so the
// kernel makes no core and no crash report. It is one flag of the process: the engine thread is
// covered too. An exec sets the flag back, so the run with another TZ (cli() in run-node.mjs)
// does this again at its own start. Where node:ffi or libc.so.6 is missing it does nothing; a
// caller can still start node with a core limit of 1 byte (CodeMode\NoCoreDump).
//
// It changes no outcome: it touches no global of the program and writes nothing.

import { isMainThread } from 'node:worker_threads';

const PR_SET_DUMPABLE = 4;

export function noCoreDump() {
  if (process.platform !== 'linux') return false;
  // node:ffi is experimental in node 26; keep its warning out of stderr.
  const emitWarning = process.emitWarning;
  process.emitWarning = () => {};
  try {
    const ffi = process.getBuiltinModule?.('node:ffi');
    if (!ffi) return false;
    const { functions } = ffi.dlopen('libc.so.6', { prctl: { arguments: ['int32', 'uint64', 'uint64', 'uint64', 'uint64'], return: 'int32' } });
    return functions.prctl(PR_SET_DUMPABLE, 0n, 0n, 0n, 0n) === 0;
  } catch {
    return false;
  } finally {
    process.emitWarning = emitWarning;
  }
}

if (isMainThread) noCoreDump();

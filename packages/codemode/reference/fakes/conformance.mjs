// The tools of the conformance cases (CodeMode\Testing\ConformanceCases::tools()), as node fakes
// for the command line: node run-node.mjs program.js --tools fakes/conformance.mjs
const items = {
  1: { id: 1, name: 'pen', price: 10, tags: ['office'] },
  2: { id: 2, name: 'ink', price: 20, tags: ['office', 'refill'] },
  3: { id: 3, name: 'pad', price: 30, tags: [] },
};

export default {
  list_ids: () => ({ items: [1, 2, 3] }),
  // Only an integer id of an item: "1", 1.5 and true are not found, as in the PHP fake.
  get_item: (a) => {
    if (!Number.isInteger(a.id) || !Object.hasOwn(items, a.id)) throw new Error(`Item ${JSON.stringify(a.id ?? null)} not found.`);
    return items[a.id];
  },
  get_user: (a) => ({ id: a.id ?? null, name: 'Ada', email: null }),
  plain_text: () => 'not json',
  echo: (a) => a,
  slow: () => new Promise((r) => setTimeout(() => r('slow done'), 300)),
  refuse: () => {
    throw new Error('Refused: the bridge did not run refuse.');
  },
  secret: () => 'hidden',
};

// Callable on the host, not listed in tools (case hidden-tool).
export const hidden = ['secret'];

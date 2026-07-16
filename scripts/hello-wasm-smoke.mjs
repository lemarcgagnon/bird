import { readFileSync } from 'node:fs';
import init, { hello_world } from '../hello-wasm/pkg/hello_wasm.js';

await init({ module_or_path: readFileSync(new URL('../hello-wasm/pkg/hello_wasm_bg.wasm', import.meta.url)) });

const message = hello_world();
if (message !== 'Hello World') {
  throw new Error(`Unexpected hello-wasm output: ${JSON.stringify(message)}`);
}

console.log('hello-wasm smoke OK: Hello World');

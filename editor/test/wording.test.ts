/// <reference types="vite/client" />
import { describe, expect, it } from 'vitest';
import lang from '../../lang/en/local_flow.php?raw';

const strings = Object.fromEntries([...lang.matchAll(/^\$string\['([^']+)'\] = '((?:[^'\\]|\\.)*)';$/gm)]
  .map(([, key, text]): [string, string] => [key ?? '', (text ?? '').replace(/\\'/g, "'")]));
const sources = Object.values(import.meta.glob<string>('../src/**/*.{ts,svelte}', { query: '?raw', import: 'default', eager: true }));
const old = /groups? of people|a group that already exists|the group it made/i;

describe('Who wording names the cohort', () => {
  it('offers Create a cohort and Pick a cohort', () => {
    expect(strings['ui:who:people']).toBe('Create a cohort');
    expect(strings['ui:who:group']).toBe('Pick a cohort');
  });

  it('no user-facing string says group of people', () => {
    expect(sources.length).toBeGreaterThan(20);
    expect(Object.entries(strings).filter(([, text]) => old.test(text))).toEqual([]);
    expect(sources.filter((text) => old.test(text))).toEqual([]);
  });
});

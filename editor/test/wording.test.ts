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

const php = Object.values(import.meta.glob<string>('../../classes/**/*.php', { query: '?raw', import: 'default', eager: true }));
const counted = /\{\$a\} (learners|courses|changes|steps|activities|sections|unsaved edits|people)\b/;
const singular = (key: string): string | undefined =>
  [`${key}one`, key.replace(/(count|text)$/, 'one')].find((one) => one !== key && strings[one] !== undefined);

describe('Counts read right for one', () => {
  const keys = Object.keys(strings).filter((key) => counted.test(strings[key] ?? ''));

  it('every count string has a singular that says 1', () => {
    expect(keys).toContain('ui:lose');
    expect(keys.filter((key) => !/\b1 (learner|course|change|step|activity|section|unsaved edit|person)\b/
      .test(strings[singular(key) ?? ''] ?? ''))).toEqual([]);
  });

  it('every place that shows a count also picks its singular', () => {
    expect(php.length).toBeGreaterThan(20);
    const missed = keys.flatMap((key) => [...sources, ...php]
      .filter((text) => text.includes(`'${key}'`) && !text.includes(`'${singular(key)}'`)).map(() => key));
    expect(missed).toEqual([]);
  });
});

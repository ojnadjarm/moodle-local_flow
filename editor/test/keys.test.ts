import { describe, expect, it } from 'vitest';
import { emptySpace, moved, pathKey } from '../src/model/keys';

const key = (k: string, mods: Partial<{ ctrlKey: boolean; metaKey: boolean; altKey: boolean }> = {}) => ({ key: k, ctrlKey: false, metaKey: false, altKey: false, ...mods });
const on = (tagName: string, isContentEditable = false) => ({ tagName, isContentEditable });

describe('pathKey', () => {
  it('Del and Backspace take the selected course out', () => {
    expect(pathKey(key('Delete'), on('BUTTON'), 'course:2', true)).toBe('remove');
    expect(pathKey(key('Backspace'), on('DIV'), 'course:2', true)).toBe('remove');
  });

  it('never acts while typing in a field', () => {
    for (const tag of ['INPUT', 'SELECT', 'TEXTAREA']) {
      expect(pathKey(key('Delete'), on(tag), 'course:2', true)).toBeNull();
      expect(pathKey(key('Escape'), on(tag), 'course:2', true)).toBeNull();
    }
    expect(pathKey(key('Backspace'), on('DIV', true), 'course:2', true)).toBeNull();
  });

  it('Esc goes back to Path settings', () => {
    expect(pathKey(key('Escape'), on('BUTTON'), 'course:2', true)).toBe('back');
  });

  it('does nothing with no course selected or with a modifier', () => {
    expect(pathKey(key('Delete'), on('BUTTON'), '', true)).toBeNull();
    expect(pathKey(key('Escape'), on('BUTTON'), '', true)).toBeNull();
    expect(pathKey(key('Backspace', { ctrlKey: true }), on('BUTTON'), 'course:2', true)).toBeNull();
    expect(pathKey(key('Delete', { metaKey: true }), on('BUTTON'), 'course:2', true)).toBeNull();
  });
});

describe('pathKey in a course flow', () => {
  it('Esc goes back to Course settings; Del never takes a step out', () => {
    expect(pathKey(key('Escape'), on('BUTTON'), 'cm:5', false)).toBe('back');
    expect(pathKey(key('Delete'), on('BUTTON'), 'cm:5', false)).toBeNull();
    expect(pathKey(key('Escape'), on('INPUT'), 'cm:5', false)).toBeNull();
  });
});

describe('emptySpace', () => {
  const at = (control: boolean) => ({ closest: () => (control ? {} : null) });

  it('a click on the list background is a click away', () => {
    expect(emptySpace(at(false))).toBe(true);
  });

  it('a click on a row, a button or a field is not', () => {
    expect(emptySpace(at(true))).toBe(false);
  });
});

describe('moved', () => {
  it('a click that stays put opens the card', () => {
    expect(moved({ x: 10, y: 10 }, { x: 12, y: 11 })).toBe(false);
  });

  it('a drag never opens it', () => {
    expect(moved({ x: 10, y: 10 }, { x: 70, y: 50 })).toBe(true);
    expect(moved({ x: 10, y: 10 }, { x: 10, y: 15 })).toBe(true);
  });

  it('a keyboard click has no pointer start and opens it', () => {
    expect(moved(null, { x: 0, y: 0 })).toBe(false);
  });
});

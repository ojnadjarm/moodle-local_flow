let table: Record<string, string> = {};

/** Sets the language strings the page sent. */
export const setStrings = (strings: Record<string, string>): void => {
  table = strings;
};

/** A language string with {$a} or {$a->name} filled in; the key itself when missing. */
export const t = (key: string, a?: string | number | Record<string, string | number>): string => {
  const text = table[key] ?? key;
  if (a === undefined) return text;
  if (typeof a === 'object') return text.replace(/\{\$a->(\w+)\}/g, (_, name: string) => String(a[name] ?? ''));
  return text.replace(/\{\$a\}/g, String(a));
};

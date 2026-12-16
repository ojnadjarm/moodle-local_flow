/** Keeps the Moodle page's title and breadcrumb on the name last saved, which the server rendered before any save. */
export const pageName = (): ((name: string) => void) => {
  let shown: string | null = null;
  return (name: string): void => {
    if (shown !== null && name !== shown) {
      document.title = document.title.replace(shown, name);
      const crumb = [...document.querySelectorAll('.breadcrumb-item')].reverse().find((li) => li.textContent?.trim() === shown);
      const leaf = crumb?.querySelector('a, span') ?? crumb;
      if (leaf) leaf.textContent = name;
    }
    shown = name;
  };
};

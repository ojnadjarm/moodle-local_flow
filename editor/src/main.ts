import { mount } from 'svelte';
import App from './ui/App.svelte';
import { AjaxGateway } from './gateway/ajax';
import { setStrings } from './strings';
import type { Scope } from './model/types';
import './ui/tokens.css';

export interface EditorConfig {
  scope: Scope;
  id: number;
  readonly: boolean;
  wwwroot: string;
  sesskey: string;
  strings: Record<string, string>;
  listurl?: string;
  contextid?: number;
  wizard?: boolean;
}

/** Mounts the editor into every root the page holds. */
export const start = (): void => {
  for (const root of document.querySelectorAll<HTMLElement>('[data-region="local-flow-editor"]')) {
    if (root.dataset['mounted']) continue;
    root.dataset['mounted'] = '1';
    const config = JSON.parse(root.dataset['config'] ?? '{}') as EditorConfig;
    setStrings(config.strings ?? {});
    root.replaceChildren();
    mount(App, { target: root, props: { config, gateway: new AjaxGateway(config) } });
  }
};

start();

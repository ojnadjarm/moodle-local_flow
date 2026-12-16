<script lang="ts">
  import Canvas from './Canvas.svelte';
  import CourseSearch from './CourseSearch.svelte';
  import Icon from './Icon.svelte';
  import Inspector from './Inspector.svelte';
  import PathSettings from './PathSettings.svelte';
  import StepList from './StepList.svelte';
  import type { FlowGateway } from '../gateway/gateway';
  import type { Command } from '../model/commands';
  import { FlowStore } from '../model/store';
  import type { Flow, FoundCourse, Loaded, PlannedWrite } from '../model/types';
  import { stepKey } from '../model/types';
  import { validate } from '../model/validate';
  import type { EditorConfig } from '../main';
  import { conflictKeys, rows } from './viewmodel';
  import { t } from '../strings';

  let { config, gateway }: { config: EditorConfig; gateway: FlowGateway } = $props();
  let loaded = $state<Loaded | null>(null);
  let flow = $state<Flow | null>(null);
  let store: FlowStore | null = null;
  let selected = $state('');
  let error = $state('');
  let edits = $state(0);
  let canUndo = $state(false);
  let canRedo = $state(false);
  let live = $state('');
  let mapOpen = $state(false);
  let conflicts = $state<Set<string>>(new Set());
  let writes = $state<PlannedWrite[] | null>(null);

  const readonly = $derived(config.readonly || (loaded?.readonly ?? false));
  const path = $derived(config.scope === 'path');
  const issues = $derived(loaded && flow ? validate(flow, loaded) : []);
  const list = $derived(loaded && flow ? rows(loaded, flow, issues, conflicts) : []);
  const free = $derived(!path && flow?.mode === 'free');

  const start = (l: Loaded): void => {
    loaded = l;
    store = new FlowStore(l.flow);
    store.subscribe((f) => {
      flow = f;
      canUndo = store?.canUndo ?? false;
      canRedo = store?.canRedo ?? false;
    });
    if (!selected && !path) selected = l.flow.steps[0] ? stepKey(l.flow.steps[0]) : '';
  };

  $effect(() => {
    gateway.load(config.scope, config.id).then(start).catch((e: Error) => (error = e.message));
  });

  const dispatch = (cmd: Command): void => {
    if (readonly || !store) return;
    store.dispatch(cmd);
    edits = store.dirty ? edits + 1 : 0;
  };
  const undo = (): void => { store?.undo(); edits = store?.dirty ? Math.max(1, edits - 1) : 0; };
  const redo = (): void => { store?.redo(); edits = store?.dirty ? edits + 1 : 0; };

  const announce = (text: string): void => { live = ''; queueMicrotask(() => (live = text)); };

  const review = async (): Promise<void> => {
    if (!flow) return;
    try {
      writes = await gateway.preview(config.scope, config.id, flow);
      conflicts = conflictKeys(writes, flow.scope);
    } catch (e) {
      error = (e as Error).message;
    }
  };

  const select = (key: string): void => {
    selected = key;
    queueMicrotask(() => document.getElementById('lf-inspector-title')?.focus());
  };
  const move = (key: string, by: number): void => {
    const index = flow?.steps.findIndex((s) => stepKey(s) === key) ?? -1;
    if (index >= 0) dispatch({ type: 'reorder', key, index: index + by });
  };
  const addCourse = (course: FoundCourse): void => {
    if (!loaded || !flow) return;
    if (!loaded.courses?.some((c) => c.id === course.id)) loaded.courses = [...(loaded.courses ?? []), course];
    dispatch({ type: 'add', step: { kind: 'course', instanceid: course.id, gates: [], label: '', x: null, y: null, settings: {}, hash: '',
      needsupdate: false, sortorder: flow.steps.length } });
  };
  const removeCourse = (key: string): void => {
    dispatch({ type: 'remove', key });
    selected = '';
  };

  const onkeydown = (e: KeyboardEvent): void => {
    const target = e.target as HTMLElement;
    if (!(e.ctrlKey || e.metaKey) || ['INPUT', 'SELECT', 'TEXTAREA'].includes(target.tagName)) return;
    if (e.key.toLowerCase() === 'z') { e.preventDefault(); if (e.shiftKey) redo(); else undo(); }
    if (e.key.toLowerCase() === 'y') { e.preventDefault(); redo(); }
  };
</script>

<!-- svelte-ignore a11y_no_static_element_interactions -->
<div class="lf-app" class:lf-app--path={path} {onkeydown}>
  {#if error}
    <p class="lf-error" role="alert">{error}</p>
  {:else if !loaded || !flow}
    <p class="lf-pad">{t('ui:loading')}</p>
  {:else}
    <header class="lf-top">
      <div class="lf-top__title">
        <span class="lf-top__name">{flow.name}</span>
        {#if edits > 0}<span class="lf-top__dirty">{t('ui:dirty', edits)}</span>{/if}
      </div>
      {#if !path}
        <div class="lf-seg" role="radiogroup" aria-label={t('ui:mode')}>
          {#each [['free', 'ui:flowfree'], ['guided', 'ui:flowguided']] as [mode, label] (mode)}
            <button type="button" role="radio" aria-checked={flow.mode === mode} class="lf-seg__btn" disabled={readonly}
              onclick={() => dispatch({ type: 'mode', mode: mode as Flow['mode'] })}>{t(label ?? '')}</button>
          {/each}
        </div>
      {/if}
      <div class="lf-top__actions">
        <button type="button" class="lf-btn lf-maptoggle" aria-expanded={mapOpen} onclick={() => (mapOpen = !mapOpen)}>{t(mapOpen ? 'ui:hidemap' : 'ui:showmap')}</button>
        <button type="button" class="lf-iconbtn" aria-label={t('ui:undo')} title={t('ui:undo')} disabled={!canUndo} onclick={undo}><Icon name="undo" /></button>
        <button type="button" class="lf-iconbtn" aria-label={t('ui:redo')} title={t('ui:redo')} disabled={!canRedo} onclick={redo}><Icon name="redo" /></button>
        <button type="button" class="lf-btn lf-btn--primary" disabled={readonly || issues.length > 0} onclick={review}>{t('ui:review')}</button>
      </div>
    </header>

    <div class="lf-body">
      <nav class="lf-pane lf-pane--list" aria-label={t('ui:list')}>
        {#if path}
          <button type="button" class="lf-settingsrow" aria-current={selected === '' ? 'true' : undefined} onclick={() => select('')}>{t('ui:pathsettings')}</button>
        {/if}
        <StepList rows={list} {selected} {path} {readonly} onselect={select} onmove={move} />
        {#if path && !readonly}
          <CourseSearch {gateway} contextid={flow.contextid} exclude={flow.steps.map((s) => s.instanceid)} onadd={addCourse} />
        {/if}
      </nav>
      <section class="lf-pane lf-pane--canvas" class:lf-pane--open={mapOpen}>
        <Canvas {flow} targets={loaded.targets ?? []} rows={list} {selected} readonly={readonly || free} {dispatch} onselect={select} {announce} />
      </section>
      <aside class="lf-pane lf-pane--inspector" aria-labelledby="lf-inspector-title">
        {#if free}
          <p class="lf-note">{t('ui:freehelp')}</p>
        {/if}
        {#if path && selected === ''}
          <PathSettings {loaded} {flow} {readonly} {dispatch} />
        {:else}
          <Inspector {loaded} {flow} {selected} {issues} {conflicts} readonly={readonly || free} {dispatch} onremove={path ? removeCourse : undefined} />
        {/if}
      </aside>
    </div>
    <p class="lf-sr" aria-live="polite">{live}</p>
  {/if}
</div>

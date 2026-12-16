<script lang="ts">
  import Canvas from './Canvas.svelte';
  import HistoryList from './HistoryList.svelte';
  import ReviewList from './ReviewList.svelte';
  import Sheet from './Sheet.svelte';
  import CourseSearch from './CourseSearch.svelte';
  import Icon from './Icon.svelte';
  import Inspector from './Inspector.svelte';
  import PathSettings from './PathSettings.svelte';
  import QuickStarts from './QuickStarts.svelte';
  import StepList from './StepList.svelte';
  import Wizard from './Wizard.svelte';
  import { moodleConfirm, type Confirm } from '../gateway/confirm';
  import { pageName } from '../gateway/page';
  import type { FlowGateway } from '../gateway/gateway';
  import type { Command } from '../model/commands';
  import { quickStart, type QuickStart } from '../model/quickstarts';
  import { FlowStore } from '../model/store';
  import type { Flow, FoundCourse, Loaded, PlannedWrite } from '../model/types';
  import { stepKey } from '../model/types';
  import { validate } from '../model/validate';
  import type { EditorConfig } from '../main';
  import { conflictKeys, rows } from './viewmodel';
  import { t } from '../strings';

  let { config, gateway, confirm = moodleConfirm }: { config: EditorConfig; gateway: FlowGateway; confirm?: Confirm } = $props();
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
  let sheet = $state<'' | 'review' | 'history'>('');
  let busy = $state(false);
  let notice = $state('');
  let wizard = $state(false);

  const readonly = $derived(config.readonly || (loaded?.readonly ?? false));
  const path = $derived(config.scope === 'path');
  const issues = $derived(loaded && flow ? validate(flow, loaded) : []);
  const list = $derived(loaded && flow ? rows(loaded, flow, issues, conflicts) : []);
  const free = $derived(!path && flow?.mode === 'free');
  const syncName = pageName();

  const start = (l: Loaded): void => {
    if (!loaded) wizard = config.wizard === true;
    loaded = l;
    edits = 0;
    writes = null;
    conflicts = new Set();
    store = new FlowStore(l.flow);
    store.subscribe((f) => {
      flow = f;
      canUndo = store?.canUndo ?? false;
      canRedo = store?.canRedo ?? false;
    });
    if (!selected && !path) selected = l.flow.steps[0] ? stepKey(l.flow.steps[0]) : '';
    if (l.flow.steps.length) wizard = false;
    if (path) syncName(l.flow.name);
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

  const run = async (work: () => Promise<string>): Promise<void> => {
    busy = true;
    try {
      notice = await work();
      announce(notice);
    } catch (e) {
      notice = (e as Error).message;
      announce(notice);
    } finally {
      busy = false;
    }
  };
  const reload = async (): Promise<void> => start(await gateway.load(config.scope, config.id));

  const review = (): Promise<void> => run(async () => {
    if (!flow) return '';
    writes = await gateway.preview(config.scope, config.id, flow);
    conflicts = conflictKeys(writes, flow.scope);
    sheet = 'review';
    return '';
  });
  const turningoff = $derived(!path && flow?.mode === 'free' && loaded?.flow.mode === 'guided');
  const renamed = $derived(path && !!flow && flow.name !== loaded?.flow.name);
  const applicable = $derived(turningoff || renamed || (writes ?? []).some((w) => !w.conflict && !w.refused));
  const apply = async (): Promise<void> => {
    if (!flow || !writes) return;
    const count = writes.filter((w) => !w.conflict && !w.refused).length;
    const text = turningoff ? 'ui:turnoff' : count === 0 ? 'ui:renameonly' : count === 1 ? 'ui:confirmone' : 'ui:confirmtext';
    if (!(await confirm(t('ui:confirmtitle'), t(text, count), t('ui:apply')))) return;
    const wanted = flow;
    await run(async () => {
      const result = await gateway.apply(config.scope, config.id, wanted);
      sheet = '';
      await reload();
      const skipped = result.skipped.length ? ` ${t('ui:skippedn', result.skipped.join(', '))}` : '';
      if (!result.applied.length && count === 0) return t('ui:renamed') + skipped;
      return t(result.applied.length === 1 ? 'ui:appliedone' : 'ui:applied', result.applied.length) + skipped;
    });
  };
  const undoLast = async (): Promise<void> => {
    if (!(await confirm(t('ui:undolast'), t('ui:undoconfirm'), t('ui:undolast')))) return;
    await run(async () => {
      await gateway.undo(config.scope, config.id);
      await reload();
      return t('ui:undone');
    });
  };

  const wizardDone = async (message: string): Promise<void> => {
    await reload();
    wizard = false;
    const url = new URL(window.location.href);
    url.searchParams.delete('wizard');
    window.history.replaceState(null, '', url);
    notice = message;
    window.scrollTo({ top: 0 });
    announce(message);
  };

  const pickStart = (start: QuickStart): void => {
    if (!loaded || !flow) return;
    dispatch({ type: 'replace', flow: quickStart(start, { ...loaded, flow }) });
    announce(t(`ui:qs:${start}`));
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
  {:else if wizard && path}
    <Wizard {loaded} {gateway} id={config.id} {confirm} ondone={wizardDone} />
  {:else}
    <header class="lf-top">
      <div class="lf-top__title">
        <span class="lf-top__name">{flow.name}</span>
        {#if edits > 0}<span class="lf-top__dirty">{t(edits === 1 ? 'ui:dirtyone' : 'ui:dirty', edits)}</span>{/if}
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
        <button type="button" class="lf-btn lf-btn--quiet" disabled={busy || readonly || !loaded.canundo || edits > 0} onclick={undoLast}>{t('ui:undolast')}</button>
        <button type="button" class="lf-btn lf-btn--quiet" onclick={() => (sheet = 'history')}>{t('ui:history')}</button>
        <button type="button" class="lf-btn lf-btn--primary" disabled={busy || readonly || issues.length > 0} onclick={review}>{t('ui:review')}</button>
      </div>
    </header>

    {#if notice}<p class="lf-notice" role="status">{notice}</p>{/if}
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
          {#if !readonly}<QuickStarts onpick={pickStart} />{/if}
        {/if}
        {#if path && selected === ''}
          <PathSettings {loaded} {flow} {readonly} {dispatch} />
        {:else}
          <Inspector {loaded} {flow} {selected} {issues} {conflicts} readonly={readonly || free} {dispatch} onremove={path ? removeCourse : undefined} />
        {/if}
      </aside>
    </div>
    {#if sheet === 'review' && writes}
      <Sheet title={t('ui:review')} onclose={() => (sheet = '')}>
        <ReviewList {writes} scope={config.scope} {loaded} {turningoff} />
        {#snippet footer()}
          <button type="button" class="lf-btn" onclick={() => (sheet = '')}>{t('ui:cancel')}</button>
          <button type="button" class="lf-btn lf-btn--primary" disabled={busy || !applicable} onclick={apply}>{t('ui:apply')}</button>
        {/snippet}
      </Sheet>
    {:else if sheet === 'history'}
      <Sheet title={t('ui:history')} onclose={() => (sheet = '')}>
        <HistoryList history={loaded.history} />
      </Sheet>
    {/if}
    <p class="lf-sr" aria-live="polite">{live}</p>
  {/if}
</div>

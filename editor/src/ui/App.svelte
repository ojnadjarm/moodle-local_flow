<script lang="ts">
  import ActivityIcon from './ActivityIcon.svelte';
  import Canvas from './Canvas.svelte';
  import Help from './Help.svelte';
  import HistoryList from './HistoryList.svelte';
  import ReviewList from './ReviewList.svelte';
  import Sheet from './Sheet.svelte';
  import CourseSearch from './CourseSearch.svelte';
  import CourseSettings from './CourseSettings.svelte';
  import Icon from './Icon.svelte';
  import Inspector from './Inspector.svelte';
  import PathSettings from './PathSettings.svelte';
  import StepList from './StepList.svelte';
  import Wizard from './Wizard.svelte';
  import { moodleConfirm, type Confirm } from '../gateway/confirm';
  import { pageName } from '../gateway/page';
  import type { FlowGateway } from '../gateway/gateway';
  import type { Command } from '../model/commands';
  import { emptySpace, pathKey } from '../model/keys';
  import { inferMode, orderState } from '../model/mode';
  import { quickStart, type QuickStart } from '../model/quickstarts';
  import { saveState } from '../model/save';
  import { FlowStore } from '../model/store';
  import type { Flow, FoundCourse, Loaded, PlannedWrite } from '../model/types';
  import { stepKey } from '../model/types';
  import { stepOf } from '../model/graph';
  import { heldBack } from '../model/held';
  import { validate } from '../model/validate';
  import type { EditorConfig } from '../main';
  import { conflictKeys, iconOf, keeps, losing, nameOf, rows } from './viewmodel';
  import { onReturn } from './onreturn';
  import { t } from '../strings';

  let { config, gateway, confirm = moodleConfirm }: { config: EditorConfig; gateway: FlowGateway; confirm?: Confirm } = $props();
  let loaded = $state<Loaded | null>(null);
  let flow = $state<Flow | null>(null);
  let store: FlowStore | null = null;
  let selected = $state('');
  let opened = $state(false);
  let error = $state('');
  let edits = $state(0);
  let canUndo = $state(false);
  let canRedo = $state(false);
  let live = $state('');
  let mapOpen = $state(false);
  let conflicts = $state<Set<string>>(new Set());
  let writes = $state<PlannedWrite[] | null>(null);
  let sheet = $state<'' | 'review' | 'history' | 'help'>('');
  let busy = $state(false);
  let notice = $state('');
  let wizard = $state(false);
  let saved = $state(false);
  let removed = $state('');
  let undoButton = $state<HTMLButtonElement>();

  const readonly = $derived(config.readonly || (loaded?.readonly ?? false));
  const path = $derived(config.scope === 'path');
  const issues = $derived(loaded && flow ? validate(flow, loaded) : []);
  const list = $derived(loaded && flow ? rows(loaded, flow, issues, conflicts) : []);
  const held = $derived(!path && loaded && flow ? heldBack(flow, loaded.targets ?? []) : []);
  const order = $derived(!path && flow ? orderState(flow) : 'order');
  const fresh = $derived(!path && !readonly && order === 'none' && !!loaded && orderState(loaded.flow) === 'none');
  const wanted = (f: Flow): Flow => ({ ...f, mode: inferMode(f) });
  const syncName = pageName();

  const start = (l: Loaded): void => {
    const first = !loaded;
    if (first) wizard = config.wizard === true;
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
    if (l.flow.steps.length) wizard = false;
    if (path) syncName(l.flow.name);
  };

  $effect(() => {
    gateway.load(config.scope, config.id, config.contextid).then(start).catch((e: Error) => (error = e.message));
  });

  $effect(() => onReturn(async () => {
    if (!loaded || wizard) return;
    if (!path) loaded.targets = (await gateway.load(config.scope, config.id)).targets;
    else if (loaded.courses?.length) loaded.courses = await gateway.readCourses(loaded.courses.map((c) => c.id), loaded.flow.contextid);
  }));

  const dispatch = (cmd: Command): void => {
    if (readonly || !store) return;
    store.dispatch(cmd);
    edits = store.dirty ? edits + 1 : 0;
    saved = false;
    removed = '';
  };
  const undo = (): void => {
    store?.undo();
    edits = store?.dirty ? Math.max(1, edits - 1) : 0;
    if (removed) { removed = ''; notice = ''; }
  };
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

  const plan = async (): Promise<void> => {
    if (!flow) return;
    writes = await gateway.preview(config.scope, config.id, wanted(flow));
    conflicts = conflictKeys(writes, flow.scope);
  };
  const review = (): Promise<void> => run(async () => {
    await plan();
    sheet = 'review';
    return '';
  });
  const turningoff = $derived(!path && order === 'none' && loaded?.flow.mode === 'guided');
  const renamed = $derived(path && !!flow && flow.name !== loaded?.flow.name);
  const repeople = $derived(path && !!flow && (flow.cohortid !== loaded?.flow.cohortid
    || JSON.stringify(flow.people ?? null) !== JSON.stringify(loaded?.flow.people ?? null)));
  const applicable = $derived(turningoff || renamed || repeople || (writes ?? []).some((w) => !w.conflict && !w.refused));
  const pending = $derived(edits > 0 || (!!flow && flow.steps.some((s) => s.needsupdate)));
  const saving = $derived(saveState({ pending, issues: issues.length, busy, readonly }));
  const apply = async (): Promise<void> => {
    if (!flow || !writes) return;
    const count = writes.filter((w) => !w.conflict && !w.refused).length;
    const text = turningoff ? 'ui:turnoff' : count === 0 ? (repeople ? 'ui:peopleonly' : 'ui:renameonly')
      : count === 1 ? 'ui:confirmone' : 'ui:confirmtext';
    const lose = writes.reduce((n, w) => n + (w.conflict || w.refused ? 0 : w.lose), 0);
    const impact = (lose ? ` ${losing(lose)}.` : '') + (keeps(writes) ? ` ${t('ui:keepall')}` : '');
    if (!(await confirm(t('ui:confirmtitle'), t(text, count) + impact, t('ui:apply')))) return;
    const sent = wanted(flow);
    const peopleonly = repeople;
    await run(async () => {
      const result = await gateway.apply(config.scope, config.id, sent);
      sheet = '';
      await reload();
      saved = true;
      const skipped = result.skipped.length ? ` ${t('ui:skippedn', result.skipped.join(', '))}` : '';
      if (!result.applied.length && count === 0) return t(peopleonly ? 'ui:peoplesaved' : 'ui:renamed') + skipped;
      return t(result.applied.length === 1 ? 'ui:appliedone' : 'ui:applied', result.applied.length) + skipped;
    });
  };
  let inflight = false;
  const save = async (): Promise<void> => {
    if (!saving.enabled || inflight) return;
    inflight = true;
    try {
      let planned = false;
      await run(async () => { await plan(); planned = true; return ''; });
      if (!planned) return;
      if (applicable) await apply();
      else { notice = t('ui:nochanges'); announce(notice); }
    } finally {
      inflight = false;
    }
  };
  const undoLast = async (): Promise<void> => {
    if (!(await confirm(t('ui:undolast'), t('ui:undoconfirm'), t('ui:undolast')))) return;
    await run(async () => {
      await gateway.undo(config.scope, config.id);
      await reload();
      return t('ui:undone');
    });
  };

  const wizardDone = async (message: string, id: number): Promise<void> => {
    config.id = id;
    await reload();
    wizard = false;
    const url = new URL(window.location.href);
    url.searchParams.delete('wizard');
    url.searchParams.delete('contextid');
    url.searchParams.set('id', String(id));
    window.history.replaceState(null, '', url);
    notice = message;
    window.scrollTo({ top: 0 });
    announce(message);
  };

  const pickStart = (start: QuickStart): void => {
    if (!loaded || !flow) return;
    dispatch({ type: 'replace', flow: quickStart(start, { ...loaded, flow }) });
    sheet = '';
    announce(t(`ui:qs:${start}`));
  };

  const open = (key: string): void => {
    selected = key;
    opened = true;
  };
  const card = $derived(opened && flow && selected ? stepOf(flow, selected) : undefined);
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
    const name = list.find((r) => r.key === key)?.name ?? key;
    dispatch({ type: 'remove', key });
    selected = '';
    opened = false;
    removed = key;
    notice = t('ui:removed', name);
    announce(notice);
    queueMicrotask(() => undoButton?.focus());
  };
  const undoRemove = (): void => {
    const key = removed;
    undo();
    removed = '';
    notice = '';
    selected = key;
    queueMicrotask(() => document.querySelector<HTMLElement>(`nav.lf-pane--list .lf-row[data-key="${key}"]`)?.focus());
  };
  const back = (): void => { selected = ''; opened = false; };
  const closeCard = (): void => { opened = false; };
  const onlistclick = (e: MouseEvent): void => { if (selected && emptySpace(e.target as Element)) back(); };
  const edgeSelected = (): boolean => !!document.querySelector('.lf-canvas .svelte-flow__edge.selected');

  const onkeydown = (e: KeyboardEvent): void => {
    const target = e.target as HTMLElement;
    if (!(e.ctrlKey || e.metaKey) || ['INPUT', 'SELECT', 'TEXTAREA'].includes(target.tagName)) return;
    if (e.key.toLowerCase() === 'z') { e.preventDefault(); if (e.shiftKey) redo(); else undo(); }
    if (e.key.toLowerCase() === 'y') { e.preventDefault(); redo(); }
  };
  const onwindowkey = (e: KeyboardEvent): void => {
    if (!loaded || (wizard && path)) return;
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); save(); return; }
    const target = e.target as HTMLElement;
    if (e.key === '?' && !sheet && !opened && !['INPUT', 'SELECT', 'TEXTAREA'].includes(target.tagName) && !target.isContentEditable) {
      e.preventDefault();
      sheet = 'help';
      return;
    }
    const inside = target === document.body || !!target.closest?.('.lf-app');
    const action = !sheet && inside ? pathKey(e, target, selected, path) : null;
    if (action === 'remove' && !readonly && !edgeSelected()) {
      e.preventDefault();
      removeCourse(selected);
    } else if (action === 'back') {
      e.preventDefault();
      back();
    }
  };

  $effect(() => {
    if (edits === 0 || readonly) return;
    const warn = (e: BeforeUnloadEvent): void => e.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  });
</script>

<svelte:window onkeydown={onwindowkey} />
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
        {#if edits > 0}<span class="lf-top__dirty">{t(edits === 1 ? 'ui:dirtyone' : 'ui:dirty', edits)}</span>
        {:else if saved}<span class="lf-top__saved"><Icon name="check" />{t('ui:saved')}</span>{/if}
      </div>
      <div class="lf-top__actions">
        <button type="button" class="lf-btn lf-btn--quiet" aria-haspopup="dialog" title={t('ui:help:key')} onclick={() => (sheet = 'help')}><Icon name="help" />{t('ui:help')}</button>
        <button type="button" class="lf-btn lf-maptoggle" aria-expanded={mapOpen} onclick={() => (mapOpen = !mapOpen)}>{t(mapOpen ? 'ui:hidemap' : 'ui:showmap')}</button>
        <button type="button" class="lf-iconbtn" aria-label={t('ui:undo')} title={t('ui:undo')} disabled={!canUndo} onclick={undo}><Icon name="undo" /></button>
        <button type="button" class="lf-iconbtn" aria-label={t('ui:redo')} title={t('ui:redo')} disabled={!canRedo} onclick={redo}><Icon name="redo" /></button>
        <button type="button" class="lf-btn lf-btn--quiet" disabled={busy || readonly || !loaded.canundo || edits > 0} onclick={undoLast}>{t('ui:undolast')}</button>
        <button type="button" class="lf-btn lf-btn--quiet" onclick={() => (sheet = 'history')}>{t('ui:history')}</button>
        <button type="button" class="lf-btn lf-btn--quiet" disabled={busy || readonly || issues.length > 0} onclick={review}>{t('ui:review')}</button>
        <span class="lf-savewrap" title={saving.reason ? t(saving.reason) : undefined}>
          <button type="button" class="lf-btn lf-btn--primary lf-save" disabled={!saving.enabled} title={saving.enabled ? t('ui:save:key') : undefined}
            aria-describedby={saving.reason ? 'lf-save-why' : undefined} onclick={save}>{t('ui:apply')}</button>
        </span>
        {#if saving.reason}<span class="lf-sr" id="lf-save-why">{t(saving.reason)}</span>{/if}
      </div>
    </header>

    {#if !path}
      <p class="lf-modeline" data-order={order}>{t(`ui:order:${order}`)}
        {#if fresh}<button type="button" class="lf-linkbtn" onclick={() => (sheet = 'help')}>{t('ui:help:hint')}</button>{/if}
      </p>
      {#each held as h, i (i)}
        <p class="lf-held"><Icon name="warn" /> {t('ui:heldback', { hidden: `“${h.hidden}”`, waiting: h.waiting.map((name) => `“${name}”`).join(', ') })}</p>
      {/each}
    {/if}
    {#if notice}<p class="lf-notice" role="status">{notice}
      {#if removed}<button type="button" class="lf-linkbtn" bind:this={undoButton} title={t('ui:undo')} onclick={undoRemove}>{t('ui:undoremove')}</button>{/if}
    </p>{/if}
    <div class="lf-body">
      <!-- svelte-ignore a11y_click_events_have_key_events, a11y_no_noninteractive_element_interactions -->
      <nav class="lf-pane lf-pane--list" aria-label={t('ui:list')} onclick={onlistclick}>
        <button type="button" class="lf-settingsrow" aria-current={selected === '' ? 'true' : undefined}
          onclick={back}>{t(path ? 'ui:pathsettings' : 'ui:coursesettings')}</button>
        <StepList rows={list} {selected} {path} {readonly} onselect={open} onmove={move} />
        {#if path && !readonly}
          <CourseSearch {gateway} contextid={flow.contextid} exclude={flow.steps.map((s) => s.instanceid)} onadd={addCourse} />
        {/if}
      </nav>
      <section class="lf-pane lf-pane--canvas" class:lf-pane--open={mapOpen}>
        <Canvas {flow} targets={loaded.targets ?? []} rows={list} {selected} {readonly} {dispatch} onselect={open} {announce} onpaneclick={back} />
      </section>
      <aside class="lf-pane lf-pane--inspector" aria-labelledby="lf-inspector-title">
        {#if path}
          <PathSettings {loaded} {flow} {readonly} {dispatch} {gateway} />
        {:else}
          <CourseSettings {order} courseid={config.id} wwwroot={config.wwwroot} onhelp={() => (sheet = 'help')} />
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
    {:else if sheet === 'help'}
      <Sheet title={t('ui:help')} onclose={() => (sheet = '')}>
        <Help {path} {readonly} {fresh} onpick={pickStart} />
      </Sheet>
    {/if}
    {#if card}
      <Sheet card kicker={t(path ? 'ui:course' : `ui:kind:${card.kind}`)} title={nameOf(loaded, selected)} onclose={closeCard}>
        {#snippet icon()}{#if loaded && iconOf(loaded, selected)}<ActivityIcon icon={iconOf(loaded, selected)} />{/if}{/snippet}
        <Inspector {loaded} {flow} {selected} {issues} {conflicts} {readonly} {dispatch} wwwroot={config.wwwroot}
          onremove={path ? removeCourse : undefined} />
        {#snippet footer()}
          <button type="button" class="lf-btn lf-btn--primary" onclick={closeCard}>{t('ui:carddone')}</button>
        {/snippet}
      </Sheet>
    {/if}
    <p class="lf-sr" aria-live="polite">{live}</p>
  {/if}
</div>

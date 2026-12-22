<script lang="ts">
  import CourseSearch from './CourseSearch.svelte';
  import DateField from './DateField.svelte';
  import FinishedField from './FinishedField.svelte';
  import LockField from './LockField.svelte';
  import Icon from './Icon.svelte';
  import ReviewList from './ReviewList.svelte';
  import Sheet from './Sheet.svelte';
  import WhoField from './WhoField.svelte';
  import type { Confirm } from '../gateway/confirm';
  import type { Command } from '../model/commands';
  import { hasWho } from '../model/who';
  import type { FlowGateway } from '../gateway/gateway';
  import type { Loaded, PlannedWrite } from '../model/types';
  import { SCREENS, addCourse, blockers, moveCourse, refreshCourses, startWizard, wizardFlow, type Shape } from '../model/wizard';
  import { defaultRule } from '../model/finished';
  import { day, health, losing } from './viewmodel';
  import { onReturn } from './onreturn';
  import { untrack } from 'svelte';
  import { t } from '../strings';

  let { loaded, gateway, id, confirm, ondone }: {
    loaded: Loaded; gateway: FlowGateway; id: number; confirm: Confirm; ondone: (message: string, id: number) => void;
  } = $props();

  let wz = $state(untrack(() => startWizard(loaded)));
  let at = $state(0);
  let tried = $state(false);
  let writes = $state<PlannedWrite[] | null>(null);
  let busy = $state(false);
  let failure = $state('');
  let lose = 0;
  let dragged = 0;
  let heading = $state<HTMLHeadingElement>();
  const screen = $derived(SCREENS[at] ?? 'shape');
  const shapes: Shape[] = ['linear', 'any', 'blank'];
  const flow = $derived(wizardFlow(loaded.flow, wz));
  const problems = $derived(tried ? blockers(wz, screen) : []);
  const reviewLoaded = $derived({ ...loaded, courses: wz.courses });

  const go = async (to: number): Promise<void> => {
    if (to > at && blockers(wz, screen).length) {
      tried = true;
      return;
    }
    tried = false;
    if (to >= SCREENS.length) {
      if (await review(false)) await apply();
      return;
    }
    at = to;
    queueMicrotask(() => heading?.focus());
  };
  const review = async (show = true): Promise<boolean> => {
    busy = true;
    failure = '';
    try {
      const planned = await gateway.preview('path', id, flow);
      if (show) writes = planned;
      else lose = planned.reduce((n, w) => n + (w.conflict || w.refused ? 0 : w.lose), 0);
      return true;
    } catch (e) {
      failure = (e as Error).message;
      return false;
    } finally {
      busy = false;
    }
  };
  const peek = (): void => {
    tried = blockers(wz, screen).length > 0;
    if (!tried) review();
  };
  const apply = async (): Promise<void> => {
    const lost = writes ? writes.reduce((n, w) => n + (w.conflict || w.refused ? 0 : w.lose), 0) : lose;
    const question = t(wz.courses.length === 1 ? 'ui:wz:confirmone' : 'ui:wz:confirm', wz.courses.length) + (lost ? ` ${losing(lost)}.` : '');
    if (!(await confirm(t('ui:confirmtitle'), question, t('ui:apply')))) return;
    busy = true;
    try {
      const result = await gateway.apply('path', id, flow);
      writes = null;
      ondone(t(result.applied.length === 1 ? 'ui:appliedone' : 'ui:applied', result.applied.length), result.id ?? id);
    } catch (e) {
      failure = (e as Error).message;
    } finally {
      busy = false;
    }
  };
  $effect(() => {
    if (!wz.courses.length) return;
    const warn = (e: BeforeUnloadEvent): void => e.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  });
  $effect(() => onReturn(async () => {
    if (wz.courses.length) wz = refreshCourses(wz, await gateway.readCourses(wz.courses.map((c) => c.id), loaded.flow.contextid));
  }));
  const setWho = (cmd: Command): void => {
    if (cmd.type === 'people') wz = { ...wz, people: cmd.people, cohortid: cmd.cohortid ?? wz.cohortid };
    else if (cmd.type === 'cohort') wz = { ...wz, cohortid: cmd.cohortid };
  };
  const setDate = (courseid: number, which: 'starts' | 'ends', time: number | null): void => {
    const now = { ...(wz.dates[courseid] ?? {}) };
    if (time === null) delete now[which];
    else now[which] = time;
    wz.dates = { ...wz.dates, [courseid]: now };
  };
</script>

<div class="lf-wizard">
  <ol class="lf-steps" aria-label={t('ui:wz:steps')}>
    {#each SCREENS as s, i (s)}
      <li class="lf-steps__item" class:lf-steps__item--done={i < at} aria-current={i === at ? 'step' : undefined}>
        <span class="lf-steps__num">{#if i < at}<Icon name="check" size={12} />{:else}{i + 1}{/if}</span>
        <span class="lf-steps__label">{t(`ui:wz:step:${s}`)}</span>
      </li>
    {/each}
  </ol>

  <div class="lf-wizard__body">
    <h2 class="lf-wizard__title" tabindex="-1" bind:this={heading}>{t(`ui:wz:${screen}title`)}</h2>

    {#if screen === 'shape'}
      <div class="lf-field">
        <label for="lf-wz-name">{t('ui:name')}</label>
        <input id="lf-wz-name" type="text" maxlength="255" placeholder={t('ui:wz:nameexample')} bind:value={wz.name} />
      </div>
      <fieldset class="lf-field">
        <legend>{t('ui:wz:shape')}</legend>
        <div class="lf-choices">
          {#each shapes as shape (shape)}
            <label class="lf-choice" class:lf-choice--on={wz.shape === shape}>
              <input type="radio" name="lf-wz-shape" value={shape} bind:group={wz.shape} />
              <span><span class="lf-choice__name">{t(`ui:wz:${shape}`)}</span><span class="lf-help lf-block">{t(`ui:wz:${shape}help`)}</span></span>
            </label>
          {/each}
        </div>
      </fieldset>
    {:else if screen === 'courses'}
      <CourseSearch {gateway} contextid={loaded.flow.contextid} exclude={wz.courses.map((c) => c.id)}
        onadd={(c) => (wz = addCourse(wz, c))} />
      {#if wz.courses.length}
        <p class="lf-help">{t('ui:wz:orderhelp')}</p>
        <ol class="lf-order">
          {#each wz.courses as c, i (c.id)}
            <li class="lf-order__item" draggable="true" ondragstart={() => (dragged = c.id)} ondragover={(e) => e.preventDefault()}
              ondrop={(e) => { e.preventDefault(); wz = moveCourse(wz, dragged, i); }}>
              <span class="lf-order__grip" aria-hidden="true"><Icon name="grip" /></span>
              <span class="lf-order__num">{i + 1}</span>
              <span class="lf-order__main"><span class="lf-order__name">{c.name}</span><span class="lf-help">{health(c)}</span></span>
              <span class="lf-order__actions">
                <button type="button" class="lf-iconbtn" aria-label={t('ui:moveup', c.name)} disabled={i === 0}
                  onclick={() => (wz = moveCourse(wz, c.id, i - 1))}><Icon name="up" /></button>
                <button type="button" class="lf-iconbtn" aria-label={t('ui:movedown', c.name)} disabled={i === wz.courses.length - 1}
                  onclick={() => (wz = moveCourse(wz, c.id, i + 1))}><Icon name="down" /></button>
                <button type="button" class="lf-iconbtn" aria-label={t('ui:remove', c.name)}
                  onclick={() => (wz = { ...wz, courses: wz.courses.filter((x) => x.id !== c.id) })}><Icon name="x" /></button>
              </span>
            </li>
          {/each}
        </ol>
      {:else}
        <p class="lf-empty lf-empty--flush">{t('ui:wz:nocourses')}</p>
      {/if}
    {:else if screen === 'finished'}
      <p class="lf-help">{t('ui:wz:finishedhelp')}</p>
      <ul class="lf-wzcourses">
        {#each wz.courses as c (c.id)}
          <li class="lf-wzcourse">
            <span class="lf-order__name">{c.name}</span>
            <FinishedField course={c} rule={wz.rules[c.id] ?? defaultRule(c)} readonly={false} idbase={`lf-wz-${c.id}`}
              onchange={(rule) => (wz.rules = { ...wz.rules, [c.id]: rule })} />
          </li>
        {/each}
      </ul>
    {:else}
      <WhoField {loaded} {gateway} pathid={id} people={wz.people} cohortid={wz.cohortid} courses={wz.courses} readonly={false}
        idbase="lf-wz" onchange={setWho} />
      <LockField policy={wz.policy} names={wz.courses.map((c) => c.name)} haswho={hasWho(wz)} readonly={false} idbase="lf-wz"
        onchange={(p) => (wz.policy = p)} />
      <h3 class="lf-kicker">{t('ui:wz:when')}</h3>
      <ul class="lf-wzcourses">
        {#each wz.courses as c (c.id)}
          <li class="lf-wzcourse">
            <span class="lf-order__name">{c.name}</span>
            <span class="lf-help">{t('ui:wz:now', { start: c.startdate ? day(c.startdate) : '—', end: c.enddate ? day(c.enddate) : '—' })}</span>
            <div class="lf-dates">
              <DateField id={`lf-wz-starts-${c.id}`} label={t('ui:starts')} time={wz.dates[c.id]?.starts} onchange={(time) => setDate(c.id, 'starts', time)} />
              <DateField id={`lf-wz-ends-${c.id}`} label={t('ui:ends')} time={wz.dates[c.id]?.ends} onchange={(time) => setDate(c.id, 'ends', time)} />
            </div>
          </li>
        {/each}
      </ul>
    {/if}

    {#if problems.length || failure}
      <div class="lf-alert lf-alert--issue" role="alert">
        {#each problems as [key, about] (key + about)}<p>{t(key, about)}</p>{/each}
        {#if failure}<p>{failure}</p>{/if}
      </div>
    {/if}
  </div>

  <footer class="lf-wizard__foot">
    <button type="button" class="lf-btn" disabled={at === 0 || busy} onclick={() => go(at - 1)}>{t('ui:wz:back')}</button>
    {#if at === SCREENS.length - 1}
      <button type="button" class="lf-btn lf-btn--quiet" disabled={busy} onclick={peek}>{t('ui:review')}</button>
    {/if}
    <button type="button" class="lf-btn lf-btn--primary" disabled={busy} onclick={() => go(at + 1)}>
      {t(at === SCREENS.length - 1 ? 'ui:apply' : 'ui:wz:next')}
    </button>
  </footer>
</div>

{#if writes}
  <Sheet title={t('ui:review')} onclose={() => (writes = null)}>
    <ReviewList {writes} scope="path" loaded={reviewLoaded} turningoff={false} />
    {#snippet footer()}
      <button type="button" class="lf-btn" onclick={() => (writes = null)}>{t('ui:cancel')}</button>
      <button type="button" class="lf-btn lf-btn--primary" disabled={busy} onclick={apply}>{t('ui:apply')}</button>
    {/snippet}
  </Sheet>
{/if}

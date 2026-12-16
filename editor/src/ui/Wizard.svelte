<script lang="ts">
  import ActivityIcon from './ActivityIcon.svelte';
  import CourseSearch from './CourseSearch.svelte';
  import DateField from './DateField.svelte';
  import Icon from './Icon.svelte';
  import ReviewList from './ReviewList.svelte';
  import Sheet from './Sheet.svelte';
  import type { Confirm } from '../gateway/confirm';
  import type { FlowGateway } from '../gateway/gateway';
  import type { Loaded, PlannedWrite } from '../model/types';
  import { SCREENS, addCourse, blockers, moveCourse, startWizard, wizardFlow, type FinishedRule, type Shape } from '../model/wizard';
  import { day, health } from './viewmodel';
  import { untrack } from 'svelte';
  import { t } from '../strings';

  let { loaded, gateway, id, confirm, ondone }: {
    loaded: Loaded; gateway: FlowGateway; id: number; confirm: Confirm; ondone: (message: string) => void;
  } = $props();

  let wz = $state(untrack(() => startWizard(loaded)));
  let at = $state(0);
  let tried = $state(false);
  let writes = $state<PlannedWrite[] | null>(null);
  let busy = $state(false);
  let failure = $state('');
  let dragged = 0;
  let heading = $state<HTMLHeadingElement>();
  const screen = $derived(SCREENS[at] ?? 'shape');
  const shapes: Shape[] = ['linear', 'any', 'blank'];
  const rules: FinishedRule[] = ['all', 'these', 'keep'];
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
      await review();
      return;
    }
    at = to;
    queueMicrotask(() => heading?.focus());
  };
  const review = async (): Promise<void> => {
    busy = true;
    failure = '';
    try {
      writes = await gateway.preview('path', id, flow);
    } catch (e) {
      failure = (e as Error).message;
    } finally {
      busy = false;
    }
  };
  const apply = async (): Promise<void> => {
    if (!(await confirm(t('ui:confirmtitle'), t('ui:wz:confirm', wz.courses.length), t('ui:apply')))) return;
    busy = true;
    try {
      const result = await gateway.apply('path', id, flow);
      writes = null;
      ondone(t(result.applied.length === 1 ? 'ui:appliedone' : 'ui:applied', result.applied.length));
    } catch (e) {
      failure = (e as Error).message;
    } finally {
      busy = false;
    }
  };
  const pick = (courseid: number, cmid: number, on: boolean): void => {
    const now = (wz.picks[courseid] ?? []).filter((x) => x !== cmid);
    wz.picks = { ...wz.picks, [courseid]: on ? [...now, cmid] : now };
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
      <fieldset class="lf-field">
        <legend>{t('ui:finishedwhen')}</legend>
        <div class="lf-choices">
          {#each rules as rule (rule)}
            <label class="lf-choice" class:lf-choice--on={wz.rule === rule}>
              <input type="radio" name="lf-wz-rule" value={rule} bind:group={wz.rule} />
              <span><span class="lf-choice__name">{t(rule === 'all' ? 'ui:allactivities' : rule === 'these' ? 'ui:theseactivities' : 'ui:keeprule')}</span>
                <span class="lf-help lf-block">{t(`ui:wz:${rule}help`)}</span></span>
            </label>
          {/each}
        </div>
      </fieldset>
      <ul class="lf-wzcourses">
        {#each wz.courses as c (c.id)}
          <li class="lf-wzcourse">
            <span class="lf-order__name">{c.name}</span>
            <span class="lf-help">{health(c)}</span>
            {#if wz.rule === 'these' && c.activities.length && !c.health.locked}
              <details class="lf-details">
                <summary>{t('ui:wz:picked', { n: (wz.picks[c.id] ?? []).length, all: c.activities.length })}</summary>
                <ul class="lf-checks">
                  {#each c.activities as a (a.id)}
                    <li><label class="lf-check">
                      <input type="checkbox" checked={(wz.picks[c.id] ?? []).includes(a.id)} onchange={(e) => pick(c.id, a.id, e.currentTarget.checked)} />
                      <ActivityIcon icon={a.icon} size={18} /><span>{a.name}{#if !a.tracked}&nbsp;<span class="lf-help">· {t('ui:nottracked')}</span>{/if}</span>
                    </label></li>
                  {/each}
                </ul>
              </details>
            {/if}
          </li>
        {/each}
      </ul>
    {:else}
      <div class="lf-field">
        <label for="lf-wz-who">{t('ui:who')}</label>
        <select id="lf-wz-who" bind:value={wz.cohortid} aria-describedby="lf-wz-who-help">
          <option value={0}>{t('ui:nocohort')}</option>
          {#each loaded.cohorts ?? [] as c (c.id)}<option value={c.id}>{c.name}</option>{/each}
        </select>
        <p class="lf-help" id="lf-wz-who-help">{t('ui:whohelp')}</p>
      </div>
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
    <button type="button" class="lf-btn lf-btn--primary" disabled={busy} onclick={() => go(at + 1)}>
      {t(at === SCREENS.length - 1 ? 'ui:review' : 'ui:wz:next')}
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

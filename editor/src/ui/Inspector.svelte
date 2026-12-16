<script lang="ts">
  import ActivityIcon from './ActivityIcon.svelte';
  import AfterField from './AfterField.svelte';
  import Chip from './Chip.svelte';
  import DateField from './DateField.svelte';
  import type { Command } from '../model/commands';
  import type { Flow, Loaded } from '../model/types';
  import { stepKey } from '../model/types';
  import { gatesOf, stepOf } from '../model/graph';
  import type { Issue } from '../model/validate';
  import { defaultPick, describe, finishedRule, groupName, health, iconOf, nameOf, sourceChoices } from './viewmodel';
  import { t } from '../strings';

  let { loaded, flow, selected, issues, conflicts, readonly, dispatch, onremove }: {
    loaded: Loaded; flow: Flow; selected: string; issues: Issue[]; conflicts: Set<string>; readonly: boolean; dispatch: (c: Command) => void;
    onremove?: (key: string) => void;
  } = $props();

  const step = $derived(stepOf(flow, selected));
  const path = $derived(flow.scope === 'path');
  const course = $derived(path && step ? loaded.courses?.find((c) => c.id === step.instanceid) : undefined);
  const target = $derived(!path ? loaded.targets?.find((x) => x.key === selected) : undefined);
  const status = $derived(step ? describe(loaded, step, issues, conflicts) : null);
  const mine = $derived(issues.filter((i) => i.key === selected));
  const rule = $derived(step && path ? finishedRule(flow, step, course) : null);
  const hiddenUntil = $derived(step ? step.gates.some((g) => !g.show && g.type !== 'custom') : false);
  const onlyfor = $derived(step ? gatesOf(step, 'onlyfor')[0] : undefined);
  const id = (name: string): string => `lf-${name}-${selected.replace(':', '-')}`;

  const setRule = (type: 'all' | 'these' | 'keep'): void => {
    if (!step || !course) return;
    const cmids = rule?.cmids.length ? rule.cmids : defaultPick(course);
    dispatch({ type: 'stepsettings', key: selected, settings: { finished: type === 'these' ? { type, cmids } : { type } } });
  };
  const toggleActivity = (cmid: number, on: boolean): void => {
    const cmids = (rule?.cmids ?? []).filter((x) => x !== cmid);
    if (on) cmids.push(cmid);
    dispatch({ type: 'stepsettings', key: selected, settings: { finished: { type: 'these', cmids } } });
  };
</script>

{#if step && status}
  <div class="lf-inspector">
    <header class="lf-inspector__head">
      <p class="lf-kicker">{t(path ? 'ui:course' : 'ui:step')}</p>
      <h2 class="lf-inspector__title" id="lf-inspector-title" tabindex="-1">
        {#if iconOf(loaded, selected)}<ActivityIcon icon={iconOf(loaded, selected)} />{/if}{nameOf(loaded, selected)}
      </h2>
      <Chip status={status.status} words={status.words} />
      {#if course}<p class="lf-help">{health(course)}</p>{/if}
      {#if target && target.kind === 'cm' && !target.tracked}
        <p class="lf-help">{t(step.settings['track'] === true ? 'ui:willtrack' : 'ui:nottracked')}</p>
      {/if}
    </header>

    {#each mine as issue (issue.rule + (issue.about ?? ''))}
      <div class="lf-alert lf-alert--issue">
        <p>{t(`ui:issue:${issue.rule}`, issue.about ?? '')}</p>
        {#if issue.fix?.length && !readonly}
          <button type="button" class="lf-btn" onclick={() => dispatch({ type: 'track', keys: issue.fix ?? [] })}>{t('ui:fixtrack')}</button>
          <p class="lf-help">{t('ui:fixtrackhelp')}</p>
        {/if}
      </div>
    {/each}
    {#if conflicts.has(selected)}
      <div class="lf-alert"><p>{t('ui:conflict')}</p><p class="lf-help">{t('ui:conflicthelp')}</p></div>
    {:else if step.needsupdate}
      <div class="lf-alert"><p>{t('ui:needsupdate')}</p><p class="lf-help">{t('ui:needsupdatehelp')}</p></div>
    {/if}
    {#if step.gates.some((g) => g.type === 'broken')}
      <div class="lf-alert lf-alert--issue"><p>{t('ui:broken')}</p><p class="lf-help">{t('ui:brokenhelp')}</p></div>
    {/if}

    {#if path && rule && course}
      <fieldset class="lf-field">
        <legend>{t('ui:finishedwhen')}</legend>
        {#each [['all', 'ui:allactivities'], ['these', 'ui:theseactivities'], ['keep', 'ui:keeprule']] as [value, label] (value)}
          <label class="lf-radio">
            <input type="radio" name={id('finished')} {value} checked={rule.type === value} disabled={readonly || course.health.locked}
              onchange={() => setRule(value as 'all' | 'these' | 'keep')} />
            {t(label ?? '')}
          </label>
        {/each}
        {#if rule.type === 'these'}
          <ul class="lf-checks">
            {#each course.activities as a (a.id)}
              <li><label class="lf-check">
                <input type="checkbox" checked={rule.cmids.includes(a.id)} disabled={readonly || course.health.locked}
                  onchange={(e) => toggleActivity(a.id, e.currentTarget.checked)} />
                <ActivityIcon icon={a.icon} size={18} /><span>{a.name}</span>
                {#if !a.tracked}<span class="lf-help">· {t('ui:nottracked')}</span>{/if}
              </label></li>
            {/each}
          </ul>
        {/if}
      </fieldset>
    {/if}

    <AfterField {loaded} {step} choices={sourceChoices(loaded, flow, selected)} {path} {readonly} {dispatch} />

    {#if path}
      <DateField id={id('starts')} label={t('ui:starts')} time={gatesOf(step, 'starts')[0]?.time} disabled={readonly}
        onchange={(time) => dispatch({ type: 'date', key: selected, date: 'starts', time })} />
      <DateField id={id('ends')} label={t('ui:ends')} time={gatesOf(step, 'ends')[0]?.time} disabled={readonly}
        onchange={(time) => dispatch({ type: 'date', key: selected, date: 'ends', time })} />
      {#if onremove && !readonly}
        <button type="button" class="lf-btn lf-btn--quiet lf-danger" onclick={() => onremove(selected)}>{t('ui:removecourse')}</button>
      {/if}
    {:else}
      <DateField id={id('opens')} label={t('ui:opens')} time={gatesOf(step, 'opens')[0]?.time} disabled={readonly}
        onchange={(time) => dispatch({ type: 'date', key: selected, date: 'opens', time })} />
      <DateField id={id('closes')} label={t('ui:closes')} time={gatesOf(step, 'closes')[0]?.time} disabled={readonly}
        onchange={(time) => dispatch({ type: 'date', key: selected, date: 'closes', time })} />
      {#if (loaded.groups?.length ?? 0) + (loaded.groupings?.length ?? 0) > 0}
        <div class="lf-field">
          <label for={id('onlyfor')}>{t('ui:onlyforfield')}</label>
          <select id={id('onlyfor')} disabled={readonly} value={onlyfor ? `${onlyfor.target}:${onlyfor.targetid}` : ''}
            onchange={(e) => { const [target, gid] = e.currentTarget.value.split(':');
              dispatch({ type: 'onlyfor', key: selected, target: target === 'grouping' ? 'grouping' : 'group', id: gid ? Number(gid) : null }); }}>
            <option value="">{t('ui:everyone')}</option>
            {#each loaded.groups ?? [] as g (g.id)}<option value="group:{g.id}">{g.name}</option>{/each}
            {#each loaded.groupings ?? [] as g (g.id)}<option value="grouping:{g.id}">{g.name}</option>{/each}
          </select>
        </div>
      {/if}
      {#if step.kind === 'section'}
        <label class="lf-check lf-field">
          <input type="checkbox" checked={gatesOf(step, 'inorder').length > 0} disabled={readonly}
            onchange={(e) => dispatch({ type: 'inorder', key: selected, on: e.currentTarget.checked })} />
          <span>{t('ui:inorder')}<span class="lf-help lf-block">{t('ui:inorderhelp')}</span></span>
        </label>
      {/if}
      <label class="lf-check lf-field">
        <input type="checkbox" checked={hiddenUntil} disabled={readonly || !step.gates.some((g) => g.type !== 'custom')}
          onchange={(e) => dispatch({ type: 'show', key: selected, show: !e.currentTarget.checked })} />
        <span>{t('ui:hideuntil')}</span>
      </label>
      {#each step.gates.filter((g) => g.type === 'custom' || g.type === 'broken') as g, i (i)}
        <p class="lf-note">{t('ui:customkept', g.type === 'broken' ? t('ui:broken') : t('ui:custom'))}</p>
      {/each}
    {/if}
  </div>
{:else}
  <p class="lf-empty">{t('ui:empty')}</p>
{/if}

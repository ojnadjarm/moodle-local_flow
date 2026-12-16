<script lang="ts">
  import ActivityIcon from './ActivityIcon.svelte';
  import { pickable, type FinishedRule } from '../model/finished';
  import type { CourseInfo } from '../model/types';
  import { t } from '../strings';

  let { course, rule, readonly, idbase, onchange }: {
    course: CourseInfo; rule: FinishedRule; readonly: boolean; idbase: string; onchange: (rule: FinishedRule) => void;
  } = $props();

  const offered = $derived(pickable(course));
  const toggle = (cmid: number, on: boolean): void => {
    const cmids = rule.cmids.filter((x) => x !== cmid);
    onchange({ type: 'activities', cmids: on ? [...cmids, cmid] : cmids });
  };
</script>

<fieldset class="lf-field lf-finished">
  <legend>{t('ui:finishedwhen')}</legend>
  <label class="lf-radio">
    <input type="radio" name="{idbase}-finished" checked={rule.type === 'course'} disabled={readonly || !course.health.criteria}
      onchange={() => onchange({ type: 'course', cmids: [] })} />
    <span>{t('ui:coursecompletion')}
      <span class="lf-help lf-block">{course.health.criteria ? t('ui:coursecompletionhelp') : t('ui:nocriteria')}
        {#if !course.health.criteria}<a href={course.health.url} target="_blank" rel="noopener">{t('ui:setcriteria')}</a>{/if}</span>
    </span>
  </label>
  <label class="lf-radio">
    <input type="radio" name="{idbase}-finished" checked={rule.type === 'activities'} disabled={readonly}
      onchange={() => onchange({ type: 'activities', cmids: rule.cmids.length ? rule.cmids : offered.map((a) => a.id) })} />
    <span>{t('ui:theseactivities')}<span class="lf-help lf-block">{t('ui:theseactivitieshelp')}</span></span>
  </label>
  {#if rule.type === 'activities'}
    <p class="lf-help lf-picked">{t('ui:picked', { n: rule.cmids.length, all: offered.length })}</p>
    <ul class="lf-checks lf-picks">
      {#each course.activities as a (a.id)}
        <li>
          {#if a.tracked}
            <label class="lf-check">
              <input type="checkbox" checked={rule.cmids.includes(a.id)} disabled={readonly} onchange={(e) => toggle(a.id, e.currentTarget.checked)} />
              <ActivityIcon icon={a.icon} size={18} />
              <span>{a.name}<span class="lf-help lf-block">{a.conditions.join(' · ')}</span></span>
            </label>
          {:else}
            <div class="lf-check lf-check--off">
              <input type="checkbox" disabled aria-label={`${a.name}: ${t('ui:nottracked')}`} />
              <ActivityIcon icon={a.icon} size={18} />
              <span>{a.name}<span class="lf-help lf-block">{t('ui:nottracked')} ·
                <a href={a.url} target="_blank" rel="noopener" aria-label={t('ui:setcompletionfor', a.name)}>{t('ui:setcompletion')}</a></span></span>
            </div>
          {/if}
        </li>
      {/each}
    </ul>
  {/if}
</fieldset>

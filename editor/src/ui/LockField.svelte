<script lang="ts">
  import { POLICIES, type Policy } from '../model/wizard';
  import { t } from '../strings';

  let { policy, names, cohortid, readonly, idbase, onchange }: {
    policy: string; names: string[]; cohortid: number; readonly: boolean; idbase: string; onchange: (policy: Policy) => void;
  } = $props();

  const course = (i: number): string => names[i] ?? `${t('ui:course')} ${i + 1}`;
  const locked = $derived(policy === 'hidden' || policy === 'enrol');
  const later = $derived([course(1), course(2)]);
  const teacher = $derived(policy === 'open' ? 'ui:lock:listed' : policy === 'hidden' ? 'ui:lock:suspended' : 'ui:lock:absent');
</script>

<fieldset class="lf-field lf-lock">
  <legend>{t('ui:lock')}</legend>
  <div class="lf-choices lf-choices--stack">
    {#each POLICIES as p (p)}
      <label class="lf-choice" class:lf-choice--on={policy === p}>
        <input type="radio" name="{idbase}-lock" value={p} checked={policy === p} disabled={readonly} onchange={() => onchange(p)} />
        <span><span class="lf-choice__name">{t(`ui:lock:${p}`)}</span><span class="lf-help lf-block">{t(`ui:lock:${p}help`)}</span></span>
      </label>
    {/each}
  </div>
  <p class="lf-help">{t('ui:lockhelp')}</p>
  {#if locked && !cohortid}<p class="lf-note lf-note--flush">{t('ui:lock:nocohort')}</p>{/if}

  <figure class="lf-sees" aria-labelledby="{idbase}-sees">
    <figcaption id="{idbase}-sees" class="lf-kicker">{t('ui:lock:sees')}</figcaption>
    <div class="lf-sees__grid">
      <section class="lf-sees__card">
        <h4 class="lf-sees__title">{t('ui:lock:mycourses')}</h4>
        <ul class="lf-sees__list">
          <li class="lf-sees__course">{course(0)}</li>
          {#if !locked}{#each later as name (name)}<li class="lf-sees__course">{name}</li>{/each}{/if}
        </ul>
      </section>
      <section class="lf-sees__card">
        <h4 class="lf-sees__title">{t('ui:lock:mypaths')}</h4>
        <ol class="lf-sees__list">
          <li><span>{course(0)}</span><span class="lf-sees__chip lf-sees__chip--next">{t('state:upnext')}</span></li>
          {#each later as name (name)}
            <li><span class:lf-sees__dim={locked}>{name}</span>
              <span class="lf-sees__chip" class:lf-sees__chip--locked={locked}>{t(locked ? 'state:locked' : 'state:later')}</span></li>
          {/each}
        </ol>
      </section>
      <section class="lf-sees__card">
        <h4 class="lf-sees__title">{t('ui:lock:teachers', course(1))}</h4>
        <p class="lf-sees__teacher" data-mode={policy}>{t(teacher)}</p>
      </section>
    </div>
  </figure>
</fieldset>

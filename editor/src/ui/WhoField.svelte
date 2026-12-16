<script lang="ts">
  import Icon from './Icon.svelte';
  import type { FlowGateway } from '../gateway/gateway';
  import type { Command } from '../model/commands';
  import type { Loaded, Named, Person } from '../model/types';
  import { addPeople, groupChoices, switchWho, type WhoMode } from '../model/who';
  import { t } from '../strings';

  let { loaded, gateway, pathid, people, cohortid, courses, readonly, idbase, onchange }: {
    loaded: Loaded; gateway: FlowGateway; pathid: number; people: Person[] | null; cohortid: number; courses: Named[];
    readonly: boolean; idbase: string; onchange: (cmd: Command) => void;
  } = $props();

  const canpeople = $derived(loaded.who?.canpeople ?? false);
  const mode = $derived<WhoMode>(Array.isArray(people) ? 'people' : 'group');
  const choices = $derived(groupChoices(loaded));
  let query = $state('');
  let found = $state<Person[]>([]);
  let searched = $state(false);
  let from = $state('');
  let added = $state('');
  let timer: ReturnType<typeof setTimeout> | undefined;

  const search = (value: string): void => {
    query = value;
    clearTimeout(timer);
    timer = setTimeout(async () => {
      found = value.trim() ? await gateway.searchPeople(pathid, value.trim(), 0, loaded.flow.contextid) : [];
      searched = value.trim() !== '';
    }, 250);
  };
  const add = (more: Person[]): number => {
    const next = addPeople(people ?? [], more);
    added = '';
    onchange({ type: 'people', people: next });
    return next.length - (people ?? []).length;
  };
  const addCourse = async (): Promise<void> => {
    if (!from) return;
    added = t('ui:who:added', add(await gateway.searchPeople(pathid, '', Number(from), loaded.flow.contextid)));
    from = '';
  };
  const visible = $derived(found.filter((p) => !(people ?? []).some((x) => x.id === p.id)));
</script>

<fieldset class="lf-field lf-who">
  <legend>{t('ui:who')}</legend>
  {#if canpeople}
    <div class="lf-choices lf-choices--stack">
      {#each ['people', 'group'] as const as m (m)}
        <label class="lf-choice" class:lf-choice--on={mode === m}>
          <input type="radio" name="{idbase}-whomode" value={m} checked={mode === m} disabled={readonly}
            onchange={() => onchange(switchWho(m, loaded))} />
          <span><span class="lf-choice__name">{t(`ui:who:${m}`)}</span>
            {#if m === 'people'}<span class="lf-help lf-block">{t('ui:who:peoplehelp')}</span>{/if}</span>
        </label>
      {/each}
    </div>
  {:else}
    <p class="lf-note lf-note--flush">{t('ui:who:cannot')}</p>
  {/if}

  {#if mode === 'people'}
    <div class="lf-people">
      {#if !readonly}
        <label class="lf-search__label" for="{idbase}-people-search">{t('ui:who:search')}</label>
        <input id="{idbase}-people-search" type="search" placeholder={t('ui:who:searchph')} value={query} autocomplete="off"
          aria-controls="{idbase}-people-results" oninput={(e) => search(e.currentTarget.value)} />
        <ul id="{idbase}-people-results" class="lf-search__results" aria-live="polite">
          {#each visible as p (p.id)}
            <li>
              <button type="button" class="lf-result" onclick={() => { add([p]); search(''); }}>
                <Icon name="plus" />
                <span class="lf-result__main"><span class="lf-result__name">{p.name}</span>
                  {#if p.detail}<span class="lf-help">{p.detail}</span>{/if}</span>
              </button>
            </li>
          {:else}
            {#if searched}<li class="lf-help lf-pad">{t('ui:who:noresults')}</li>{/if}
          {/each}
        </ul>
        {#if courses.length}
          <div class="lf-people__from">
            <label class="lf-search__label" for="{idbase}-people-from">{t('ui:who:fromcourse')}</label>
            <div class="lf-people__row">
              <select id="{idbase}-people-from" bind:value={from}>
                <option value="">—</option>
                {#each courses as c (c.id)}<option value={String(c.id)}>{c.name}</option>{/each}
              </select>
              <button type="button" class="lf-btn" disabled={!from} onclick={addCourse}><Icon name="plus" />{t('ui:who:add')}</button>
            </div>
          </div>
        {/if}
      {/if}
      <p class="lf-help" role="status">{(people ?? []).length === 0 ? t('ui:who:none')
        : (people ?? []).length === 1 ? t('ui:who:countone') : t('ui:who:count', (people ?? []).length)}{#if added}<span class="lf-people__added">{added}</span>{/if}</p>
      {#if (people ?? []).length}
        <ul class="lf-people__list">
          {#each people ?? [] as p (p.id)}
            <li class="lf-token">{p.name}
              {#if !readonly}
                <button type="button" class="lf-token__x" aria-label={t('ui:remove', p.name)}
                  onclick={() => { added = ''; onchange({ type: 'people', people: (people ?? []).filter((x) => x.id !== p.id) }); }}>
                  <Icon name="x" size={12} /></button>
              {/if}
            </li>
          {/each}
        </ul>
      {/if}
    </div>
  {:else if choices.length}
    <select id="{idbase}-who" aria-label={t('ui:who:group')} value={String(cohortid)} disabled={readonly}
      aria-describedby="{idbase}-who-help" onchange={(e) => onchange({ type: 'cohort', cohortid: Number(e.currentTarget.value) })}>
      <option value="0">{t('ui:nocohort')}</option>
      {#each choices as c (c.id)}<option value={String(c.id)}>{c.name}</option>{/each}
    </select>
    <p class="lf-help" id="{idbase}-who-help">{t('ui:whohelp')}</p>
  {:else}
    <p class="lf-empty lf-empty--flush lf-who__empty">{t('ui:who:nogroups')}</p>
  {/if}
</fieldset>

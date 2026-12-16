<script lang="ts">
  import Icon from './Icon.svelte';
  import type { FlowGateway } from '../gateway/gateway';
  import type { FoundCourse } from '../model/types';
  import { t } from '../strings';

  let { gateway, contextid, exclude, onadd }: {
    gateway: FlowGateway; contextid: number; exclude: number[]; onadd: (course: FoundCourse) => void;
  } = $props();
  let query = $state('');
  let found = $state<FoundCourse[]>([]);
  let searched = $state(false);
  let category = $state('');
  let timer: ReturnType<typeof setTimeout> | undefined;

  const search = (value: string): void => {
    query = value;
    clearTimeout(timer);
    timer = setTimeout(async () => {
      found = value.trim() ? await gateway.searchCourses(value.trim(), contextid) : [];
      searched = value.trim() !== '';
    }, 250);
  };
  const categories = $derived([...new Set(found.map((c) => c.category))].sort());
  const visible = $derived(found.filter((c) => !exclude.includes(c.id) && (!category || c.category === category)));
</script>

<div class="lf-search">
  <label class="lf-search__label" for="lf-course-search">{t('ui:addcourse')}</label>
  <input id="lf-course-search" type="search" placeholder={t('ui:search')} value={query} oninput={(e) => search(e.currentTarget.value)}
    autocomplete="off" aria-controls="lf-course-results" />
  {#if categories.length > 1}
    <select class="lf-search__filter" aria-label={t('ui:category')} bind:value={category}>
      <option value="">{t('ui:allcategories')}</option>
      {#each categories as name (name)}<option value={name}>{name}</option>{/each}
    </select>
  {/if}
  <ul id="lf-course-results" class="lf-search__results" aria-live="polite">
    {#each visible as c (c.id)}
      <li>
        <button type="button" class="lf-result" onclick={() => { onadd(c); search(''); }}>
          <Icon name="plus" />
          <span class="lf-result__main"><span class="lf-result__name">{c.name}</span><span class="lf-help">{c.category}</span></span>
        </button>
      </li>
    {:else}
      {#if searched}<li class="lf-help lf-pad">{t('ui:noresults')}</li>{/if}
    {/each}
  </ul>
</div>

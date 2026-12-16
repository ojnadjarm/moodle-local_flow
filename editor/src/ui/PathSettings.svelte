<script lang="ts">
  import LockField from './LockField.svelte';
  import type { Command } from '../model/commands';
  import type { Flow, Loaded } from '../model/types';
  import { t } from '../strings';

  let { loaded, flow, readonly, dispatch }: { loaded: Loaded; flow: Flow; readonly: boolean; dispatch: (c: Command) => void } = $props();

  const names = $derived([...flow.steps].sort((a, b) => a.sortorder - b.sortorder)
    .map((s) => loaded.courses?.find((c) => c.id === s.instanceid)?.name ?? s.label));
</script>

<div class="lf-inspector">
  <header class="lf-inspector__head">
    <p class="lf-kicker">{t('ui:pathsettings')}</p>
  </header>
  <div class="lf-field">
    <label for="lf-path-name">{t('ui:name')}</label>
    <input id="lf-path-name" type="text" value={flow.name} disabled={readonly} maxlength="255"
      onchange={(e) => dispatch({ type: 'name', name: e.currentTarget.value })} />
  </div>
  <div class="lf-field">
    <label for="lf-path-who">{t('ui:who')}</label>
    <select id="lf-path-who" value={String(flow.cohortid)} disabled={readonly} aria-describedby="lf-path-who-help"
      onchange={(e) => dispatch({ type: 'cohort', cohortid: Number(e.currentTarget.value) })}>
      <option value="0">{t('ui:nocohort')}</option>
      {#each loaded.cohorts ?? [] as c (c.id)}<option value={String(c.id)}>{c.name}</option>{/each}
    </select>
    <p class="lf-help" id="lf-path-who-help">{t('ui:whohelp')}</p>
  </div>
  <LockField policy={flow.accesspolicy} {names} cohortid={flow.cohortid} {readonly} idbase="lf-path"
    onchange={(policy) => dispatch({ type: 'policy', policy })} />
</div>

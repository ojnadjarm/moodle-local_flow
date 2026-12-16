<script lang="ts">
  import LockField from './LockField.svelte';
  import WhoField from './WhoField.svelte';
  import type { FlowGateway } from '../gateway/gateway';
  import type { Command } from '../model/commands';
  import type { Flow, Loaded } from '../model/types';
  import { hasWho } from '../model/who';
  import { t } from '../strings';

  let { loaded, flow, readonly, dispatch, gateway }: {
    loaded: Loaded; flow: Flow; readonly: boolean; dispatch: (c: Command) => void; gateway: FlowGateway;
  } = $props();

  const courses = $derived([...flow.steps].sort((a, b) => a.sortorder - b.sortorder)
    .map((s) => ({ id: s.instanceid, name: loaded.courses?.find((c) => c.id === s.instanceid)?.name ?? s.label })));
  const names = $derived(courses.map((c) => c.name));
</script>

<div class="lf-inspector">
  <header class="lf-inspector__head">
    <h2 class="lf-kicker" id="lf-inspector-title" tabindex="-1">{t('ui:pathsettings')}</h2>
  </header>
  <div class="lf-field">
    <label for="lf-path-name">{t('ui:name')}</label>
    <input id="lf-path-name" type="text" value={flow.name} disabled={readonly} maxlength="255"
      onchange={(e) => dispatch({ type: 'name', name: e.currentTarget.value })} />
  </div>
  <WhoField {loaded} {gateway} pathid={flow.id} people={flow.people ?? null} cohortid={flow.cohortid} {courses} {readonly}
    idbase="lf-path" onchange={dispatch} />
  <LockField policy={flow.accesspolicy} {names} haswho={hasWho(flow)} {readonly} idbase="lf-path"
    onchange={(policy) => dispatch({ type: 'policy', policy })} />
</div>

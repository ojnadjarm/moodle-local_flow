<script lang="ts">
  import type { FlowGateway } from '../gateway/gateway';
  import type { Loaded } from '../model/types';
  import type { EditorConfig } from '../main';
  import { t } from '../strings';

  let { config, gateway }: { config: EditorConfig; gateway: FlowGateway } = $props();
  let loaded = $state<Loaded | null>(null);
  let error = $state('');

  $effect(() => {
    gateway.load(config.scope, config.id).then((l) => (loaded = l)).catch((e: Error) => (error = e.message));
  });
</script>

<div class="lf-app">
  {#if error}
    <p role="alert">{error}</p>
  {:else if !loaded}
    <p>{t('ui:loading')}</p>
  {:else}
    <p>{loaded.flow.name}: {loaded.flow.steps.length}</p>
  {/if}
</div>

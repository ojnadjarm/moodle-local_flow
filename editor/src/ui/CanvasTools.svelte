<script lang="ts">
  import { Panel, useNodesInitialized, useSvelteFlow } from '@xyflow/svelte';
  import Icon from './Icon.svelte';
  import { startZoom } from '../model/layout';
  import { t } from '../strings';

  let { ontidy, readonly, width }: { ontidy: () => void; readonly: boolean; width: () => number } = $props();
  const { fitView, getNodes, getNodesBounds, setViewport } = useSvelteFlow();
  const initialized = useNodesInitialized();
  const MIN_READABLE = 0.75;
  let started = false;

  const fit = (): void => { setTimeout(() => void fitView({ padding: 0.15, duration: 140 }), 30); };

  /** Starts with the whole map when it reads well, else at a readable zoom from its left edge. */
  const start = (): void => {
    const nodes = getNodes();
    if (!nodes.length) return;
    started = true;
    const box = getNodesBounds(nodes);
    const zoom = Math.min(1, (width() - 48) / box.width);
    if (zoom >= MIN_READABLE) {
      void fitView({ padding: 0.15, maxZoom: 1 });
    } else {
      const at = startZoom(nodes.map((n) => ({ x: n.position.x, width: n.measured?.width ?? 0 })), width(), MIN_READABLE);
      void setViewport({ x: 24 - box.x * at, y: 64 - box.y * at, zoom: at });
    }
  };

  $effect(() => {
    if (initialized.current && !started) start();
  });
</script>

<Panel position="top-left">
  <div class="lf-tools">
    {#if !readonly}
      <button type="button" class="lf-btn lf-btn--quiet" onclick={() => { ontidy(); fit(); }}>{t('ui:tidy')}</button>
    {/if}
    <button type="button" class="lf-iconbtn" aria-label={t('ui:fit')} title={t('ui:fit')} onclick={fit}><Icon name="fit" /></button>
  </div>
</Panel>

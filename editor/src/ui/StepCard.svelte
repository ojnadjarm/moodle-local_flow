<script lang="ts">
  import { Handle, Position, type NodeProps } from '@xyflow/svelte';
  import Chip from './Chip.svelte';
  import ActivityIcon from './ActivityIcon.svelte';
  import type { CardData } from './viewmodel';
  import { moved } from '../model/keys';

  let { id, data }: NodeProps & { data: CardData } = $props();
  const bad = $derived(data.row.status === 'issue' || data.row.status === 'broken');
  let down: { x: number; y: number } | null = null;
</script>

<div class="lf-card" class:lf-card--selected={data.selected} class:lf-card--issue={bad} class:lf-card--linking={data.linking}
  class:lf-card--cm={data.row.kind === 'cm'}>
  <Handle type="target" position={Position.Left} isConnectable={!data.readonly} />
  <button type="button" class="lf-card__body" data-key={id} aria-describedby="lf-card-help" aria-current={data.selected ? 'true' : undefined}
    onpointerdown={(e) => (down = { x: e.clientX, y: e.clientY })}
    onclick={(e) => { if (!moved(e.detail ? down : null, { x: e.clientX, y: e.clientY })) data.onselect(id); down = null; }} onkeydown={(e) => data.onkey(e, id)}>
    <span class="lf-card__name"><ActivityIcon icon={data.row.icon} fallback={data.row.kind} /><span class="lf-card__text">{data.row.name}</span></span>
    {#if data.row.status !== 'open'}
      <Chip status={data.row.status} words={data.row.words} />
    {:else if data.row.note}
      <span class="lf-card__note">{data.row.note}</span>
    {/if}
  </button>
  <Handle type="source" position={Position.Right} isConnectable={!data.readonly} />
</div>

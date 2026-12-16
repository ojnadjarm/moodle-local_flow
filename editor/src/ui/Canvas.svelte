<script lang="ts">
  import { untrack } from 'svelte';
  import { Background, MarkerType, SvelteFlow, type Connection, type Edge as XEdge, type Node } from '@xyflow/svelte';
  import '@xyflow/svelte/dist/style.css';
  import CanvasTools from './CanvasTools.svelte';
  import StepCard from './StepCard.svelte';
  import type { Command } from '../model/commands';
  import { edgesOf } from '../model/graph';
  import { positions, tidy } from '../model/layout';
  import type { Flow, Target } from '../model/types';
  import type { CardData, Row } from './viewmodel';
  import { t } from '../strings';

  let { flow, targets, rows, selected, readonly, dispatch, onselect, announce, onpaneclick }: {
    flow: Flow; targets: Target[]; rows: Row[]; selected: string; readonly: boolean;
    dispatch: (cmd: Command) => void; onselect: (key: string) => void; announce: (text: string) => void; onpaneclick: () => void;
  } = $props();

  const nodeTypes = { step: StepCard };
  const STEP = 16;
  const ARROWS: Record<string, [number, number]> = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
  let linking = $state('');
  let box = $state<HTMLDivElement>();
  let nodes = $state.raw<Node<CardData>[]>([]);
  let edges = $state.raw<XEdge[]>([]);
  const pos = $derived(positions(flow, targets));
  const name = (key: string): string => rows.find((r) => r.key === key)?.name ?? key;

  const connect = (from: string, to: string): void => {
    if (readonly || from === to) return;
    dispatch({ type: 'connect', from, to });
    announce(t('ui:connected', { to: name(to), from: name(from) }));
  };

  const onkey = (e: KeyboardEvent, key: string): void => {
    const arrow = ARROWS[e.key];
    if (arrow && !readonly) {
      e.preventDefault();
      const at = pos[key] ?? { x: 0, y: 0 };
      const by = e.shiftKey ? STEP * 4 : STEP;
      dispatch({ type: 'move', positions: { [key]: { x: at.x + arrow[0] * by, y: at.y + arrow[1] * by } } });
    } else if (e.key.toLowerCase() === 'c' && !readonly && !e.ctrlKey && !e.metaKey) {
      e.preventDefault();
      linking = key;
      announce(t('ui:connecting', name(key)));
    } else if (e.key === 'Escape' && linking) {
      e.stopPropagation();
      linking = '';
      announce(t('ui:connectcancel'));
    } else if ((e.key === 'Enter' || e.key === ' ') && linking && linking !== key) {
      e.preventDefault();
      connect(linking, key);
      linking = '';
    }
  };

  $effect(() => {
    // Rebuilt nodes keep their measured size, or the library drops their handles and edges.
    const prev = new Map(untrack(() => nodes).map((n) => [n.id, n.measured]));
    nodes = rows.map((row) => ({
      measured: prev.get(row.key),
      id: row.key, type: 'step', position: pos[row.key] ?? { x: 0, y: 0 }, draggable: !readonly, connectable: !readonly,
      deletable: false, selectable: false,
      data: { row, selected: row.key === selected, linking: row.key === linking, readonly, onselect, onkey },
    }));
  });

  $effect(() => {
    const keys = new Set(rows.map((r) => r.key));
    const seen = new Set<string>();
    edges = edgesOf(flow).flatMap((e): XEdge[] => {
      const id = `${e.from}>${e.to}>${e.kind}`;
      if (!keys.has(e.from) || !keys.has(e.to) || seen.has(id)) return [];
      seen.add(id);
      const after = e.kind === 'after';
      return [{
        id, source: e.from, target: e.to, deletable: after && !readonly, selectable: after && !readonly,
        class: after ? 'lf-edge' : 'lf-edge lf-edge--suggested', markerEnd: { type: MarkerType.ArrowClosed, width: 14, height: 14 },
        ariaLabel: t('ui:edgelabel', { to: name(e.to), from: name(e.from) }),
      }];
    });
  });

  const ondelete = ({ edges: gone }: { edges: XEdge[] }): void => {
    for (const e of gone) {
      dispatch({ type: 'disconnect', from: e.source, to: e.target });
      announce(t('ui:disconnected', { to: name(e.target), from: name(e.source) }));
    }
  };
  const onconnect = (c: Connection): void => connect(c.source, c.target);
  const ondragstop = ({ nodes: moved }: { nodes: Node[] }): void => {
    const changed = Object.fromEntries(moved.map((n) => [n.id, { x: Math.round(n.position.x), y: Math.round(n.position.y) }]));
    if (moved.some((n) => pos[n.id]?.x !== changed[n.id]?.x || pos[n.id]?.y !== changed[n.id]?.y)) dispatch({ type: 'move', positions: changed });
  };
  const ontidy = (): void => dispatch({ type: 'move', positions: tidy(flow, targets) });
</script>

<div class="lf-canvas" role="region" aria-label={t('ui:canvas')} bind:this={box}>
  <p id="lf-card-help" class="lf-sr">{t('ui:cardhelp')}</p>
  <SvelteFlow bind:nodes bind:edges {nodeTypes} minZoom={0.2} maxZoom={1.5}
    snapGrid={[8, 8]} nodesFocusable={false} deleteKey={['Delete', 'Backspace']} isValidConnection={(c) => c.source !== c.target}
    {onconnect} {ondelete} onnodedragstop={ondragstop} onpaneclick={() => { if (selected) onpaneclick(); }} proOptions={{ hideAttribution: true }}
    ariaLabelConfig={{ 'edge.a11yDescription.default': t('ui:edgehelp'), 'handle.ariaLabel': t('ui:handle') }}>
    <Background gap={16} size={1} />
    <CanvasTools {ontidy} {readonly} width={() => box?.clientWidth ?? 0} />
  </SvelteFlow>
</div>

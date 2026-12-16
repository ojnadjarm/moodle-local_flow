<script lang="ts">
  let { name, size = 14 }: { name: string; size?: number } = $props();
  const paths: Record<string, string> = {
    lock: 'M5 7V5a3 3 0 0 1 6 0v2M4 7h8v6H4z',
    calendar: 'M3 4h10v9H3zM3 7h10M6 2v3M10 2v3',
    warn: 'M8 2l6.5 11h-13zM8 6v3.5M8 11.5v.5',
    custom: 'M3 4h10M3 8h10M3 12h6',
    check: 'M3 8.5l3 3 7-7',
    up: 'M8 13V3M4 7l4-4 4 4',
    left: 'M13 8H3M7 4L3 8l4 4',
    trash: 'M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.6 8.5h5.8l.6-8.5',
    flow: 'M2 4h4v3H2zM10 9h4v3h-4zM6 5.5h2v5h2',
    down: 'M8 3v10M4 9l4 4 4-4',
    x: 'M4 4l8 8M12 4l-8 8',
    undo: 'M5 6H10a3 3 0 0 1 0 6H7M5 6l3-3M5 6l3 3',
    redo: 'M11 6H6a3 3 0 0 0 0 6h3M11 6L8 3M11 6l-3 3',
    section: 'M3 3h10v3H3zM3 8h10v5H3z',
    cm: 'M4 2h6l2 2v10H4z',
    course: 'M2 4l6-2 6 2-6 2zM4 6v4c2 1.5 6 1.5 8 0V6',
    eye: 'M1.5 8s2.5-4.5 6.5-4.5S14.5 8 14.5 8 12 12.5 8 12.5 1.5 8 1.5 8zM8 6.2a1.8 1.8 0 1 0 0 3.6 1.8 1.8 0 0 0 0-3.6z',
    open: 'M8 3a5 5 0 1 0 0 10A5 5 0 0 0 8 3z',
    plus: 'M8 3v10M3 8h10',
    fit: 'M3 6V3h3M10 3h3v3M13 10v3h-3M6 13H3v-3',
    grip: 'M6 4h.01M10 4h.01M6 8h.01M10 8h.01M6 12h.01M10 12h.01',
    help: 'M8 2.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11zM6.4 6.4a1.7 1.7 0 1 1 2.3 1.6c-.5.2-.7.6-.7 1.1v.3M8 11.2v.1',
  };
</script>

<svg class="lf-icon" width={size} height={size} viewBox="0 0 16 16" aria-hidden="true" focusable="false">
  <path d={paths[name] ?? ''} fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
</svg>

<style>
  .lf-icon { flex: none; display: inline-block; vertical-align: -2px; }
</style>

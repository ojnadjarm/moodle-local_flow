<script lang="ts">
  import { fromDateInput, toDateInput } from './viewmodel';

  let { id, label, time, onchange, disabled = false }: {
    id: string; label: string; time: number | undefined; onchange: (time: number | null) => void; disabled?: boolean;
  } = $props();
</script>

<div class="lf-field">
  <label for={id}>{label}</label>
  <input {id} type="date" value={toDateInput(time)} {disabled} onchange={(e) => { const time = fromDateInput(e.currentTarget.value); if (time !== undefined) onchange(time); }} />
</div>

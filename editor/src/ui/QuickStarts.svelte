<script lang="ts">
  import { QUICK_STARTS, type QuickStart } from '../model/quickstarts';
  import { t } from '../strings';

  let { onpick }: { onpick: (start: QuickStart) => void } = $props();
</script>

<section class="lf-quick" aria-labelledby="lf-quick-title">
  <h3 class="lf-kicker" id="lf-quick-title">{t('ui:quickstarts')}</h3>
  <p class="lf-help lf-quick__help">{t('ui:quickstartshelp')}</p>
  <ul class="lf-quick__list">
    {#each QUICK_STARTS as start (start)}
      <li>
        <button type="button" class="lf-quick__item" data-start={start} onclick={() => onpick(start)}>
          <span class="lf-quick__name">{t(`ui:qs:${start}`)}</span>
          <span class="lf-help">{t(`ui:qs:${start}help`)}</span>
        </button>
      </li>
    {/each}
  </ul>
</section>

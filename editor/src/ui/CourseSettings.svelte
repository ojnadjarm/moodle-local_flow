<script lang="ts">
  import Icon from './Icon.svelte';
  import { t } from '../strings';

  let { order, courseid, wwwroot, onhelp }: { order: string; courseid: number; wwwroot: string; onhelp: () => void } = $props();
</script>

<div class="lf-inspector">
  <header class="lf-inspector__head">
    <h2 class="lf-kicker" id="lf-inspector-title" tabindex="-1">{t('ui:coursesettings')}</h2>
    <p class="lf-help">{t(`ui:order:${order}`)}</p>
    <div class="lf-inspector__actions">
      <a class="lf-btn" href="{wwwroot}/course/completion.php?id={courseid}"><Icon name="check" />{t('ui:coursecompletion')}</a>
      <button type="button" class="lf-btn lf-btn--quiet" aria-haspopup="dialog" onclick={onhelp}><Icon name="help" />{t('ui:help')}</button>
    </div>
  </header>
  <p class="lf-help">{t('ui:help:pick')}</p>
</div>

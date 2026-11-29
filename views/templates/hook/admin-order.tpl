<div class="card">
  <div class="card-header"><h3 class="card-header-title">ClicToPay</h3></div>
  <div class="card-body">
    <dl>
      <dt>{l s='Payment attempt' mod='clictopay'}</dt>
      <dd><code>{$ctp_number|escape:'html':'UTF-8'}</code></dd>
      <dt>{l s='Last gateway status' mod='clictopay'}</dt>
      <dd>{$ctp_gateway_status|escape:'html':'UTF-8'}</dd>
      <dt>{l s='Last status check attempt (UTC)' mod='clictopay'}</dt>
      <dd>{$ctp_checked_at|escape:'html':'UTF-8'}</dd>
    </dl>
    {if $ctp_can_check}
      <form method="post" action="{$ctp_action|escape:'html':'UTF-8'}">
        <input type="hidden" name="ctp_token" value="{$ctp_token|escape:'html':'UTF-8'}">
        <button class="btn btn-outline-primary" type="submit" name="ctp_check_order" value="{$ctp_order_id|intval}">{l s='Verify gateway status' mod='clictopay'}</button>
      </form>
    {/if}
  </div>
</div>

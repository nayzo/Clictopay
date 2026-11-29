<div class="panel">
  <h3>ClicToPay</h3>
  <form method="post" action="{$ctp_action|escape:'html':'UTF-8'}" class="form-horizontal">
    <input type="hidden" name="ctp_token" value="{$ctp_token|escape:'html':'UTF-8'}">
    <div class="form-group">
      <label for="ctp-mode" class="control-label col-lg-3">{l s='Environment' mod='clictopay'}</label>
      <div class="col-lg-6">
        <select id="ctp-mode" name="ctp_mode">
          <option value="test"{if $ctp_mode === 'test'} selected{/if}>{l s='Test' mod='clictopay'}</option>
          <option value="production"{if $ctp_mode === 'production'} selected{/if}>{l s='Production' mod='clictopay'}</option>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label for="ctp-login" class="control-label col-lg-3">{l s='Merchant login' mod='clictopay'}</label>
      <div class="col-lg-6"><input id="ctp-login" type="text" name="ctp_login" maxlength="128" value="{$ctp_login|escape:'html':'UTF-8'}" autocomplete="off" required></div>
    </div>
    <div class="form-group">
      <label for="ctp-password" class="control-label col-lg-3">{l s='Merchant password' mod='clictopay'}</label>
      <div class="col-lg-6">
        <input id="ctp-password" type="password" name="ctp_password" maxlength="512" autocomplete="new-password" aria-describedby="ctp-password-help">
        <p id="ctp-password-help" class="help-block">{l s='Leave blank to keep the saved password.' mod='clictopay'}</p>
      </div>
    </div>
    <div class="form-group">
      <label for="ctp-language" class="control-label col-lg-3">{l s='Payment page language' mod='clictopay'}</label>
      <div class="col-lg-6">
        <select id="ctp-language" name="ctp_language">
          <option value="fr"{if $ctp_language === 'fr'} selected{/if}>{l s='French' mod='clictopay'}</option>
          <option value="en"{if $ctp_language === 'en'} selected{/if}>{l s='English' mod='clictopay'}</option>
        </select>
      </div>
    </div>
    <div class="form-group">
      <span class="control-label col-lg-3">{l s='Allowed currencies' mod='clictopay'}</span>
      <div class="col-lg-6">
        {foreach $ctp_currencies as $currency}
          <label class="checkbox-inline">
            <input type="checkbox" name="ctp_currencies[]" value="{$currency.iso|escape:'html':'UTF-8'}"{if $currency.enabled} checked{/if}>
            {$currency.iso|escape:'html':'UTF-8'}
          </label>
        {/foreach}
        <p class="help-block">{l s='Also enable these currencies in the PrestaShop payment preferences.' mod='clictopay'}</p>
      </div>
    </div>
    <div class="form-group">
      <label for="ctp-state" class="control-label col-lg-3">{l s='Paid order status' mod='clictopay'}</label>
      <div class="col-lg-6">
        <select id="ctp-state" name="ctp_state">
          {foreach $ctp_states as $state}
            <option value="{$state.id_order_state|intval}"{if $ctp_state == $state.id_order_state} selected{/if}>{$state.name|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
      </div>
    </div>
    <div class="form-group">
      <label for="ctp-debug" class="control-label col-lg-3">{l s='Debug log' mod='clictopay'}</label>
      <div class="col-lg-6"><input id="ctp-debug" type="checkbox" name="ctp_debug" value="1"{if $ctp_debug === '1'} checked{/if}></div>
    </div>
    <div class="panel-footer">
      <button class="btn btn-default pull-right" type="submit" name="ctp_submit" value="save">{l s='Save' mod='clictopay'}</button>
    </div>
  </form>
  <form method="post" action="{$ctp_action|escape:'html':'UTF-8'}">
    <input type="hidden" name="ctp_token" value="{$ctp_token|escape:'html':'UTF-8'}">
    <button class="btn btn-default" type="submit" name="ctp_submit" value="test">{l s='Test saved connection' mod='clictopay'}</button>
  </form>
</div>
<div class="panel">
  <h3>{l s='Reconciliation' mod='clictopay'}</h3>
  <p>{l s='Send an HTTPS POST to the URL below with the X-Clictopay-Token header. Keep the token private.' mod='clictopay'}</p>
  <dl>
    <dt>{l s='Cron URL' mod='clictopay'}</dt>
    <dd><code>{$ctp_cron_url|escape:'html':'UTF-8'}</code></dd>
    <dt>{l s='Cron token' mod='clictopay'}</dt>
    <dd><details><summary>{l s='Show token' mod='clictopay'}</summary><code>{$ctp_cron_token|escape:'html':'UTF-8'}</code></details></dd>
  </dl>
</div>

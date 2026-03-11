{extends file='page.tpl'}

{block name='page_title'}
  {l s='CSV Cart Import' mod='csvcartimport'}
{/block}

{block name='page_content'}
  <div class="csvcartimport">
    <p>
      {l s='Upload a CSV file containing product references and quantities. Delimiter can be ; or ,.' mod='csvcartimport'}
      <br>
      {l s='Limits:' mod='csvcartimport'} {$max_size_mb}MB, {$max_rows} {l s='rows' mod='csvcartimport'}.
    </p>

    <p>
      <a href="{$download_url|escape:'html':'UTF-8'}" class="btn btn-outline-primary">
        {l s='Download CSV Template' mod='csvcartimport'}
      </a>
    </p>

    <form method="post" enctype="multipart/form-data" action="{$action_url|escape:'html':'UTF-8'}">
      <input type="hidden" name="token" value="{$token|escape:'html':'UTF-8'}">

      <div class="form-group">
        <label for="csv_file">{l s='CSV file' mod='csvcartimport'}</label>
        <input type="file" class="form-control" name="csv_file" id="csv_file" accept=".csv,text/csv" required>
        <small class="form-text text-muted">
          {l s='Format: reference;qty (header optional).' mod='csvcartimport'}
        </small>
      </div>

      <button type="submit" name="submitCsvCartImport" class="btn btn-primary">
        {l s='Import to Cart' mod='csvcartimport'}
      </button>
    </form>

    {if isset($report) && $report}
      <hr>
      <h3>{l s='Import Result' mod='csvcartimport'}</h3>

      <ul>
        <li>{l s='Rows processed:' mod='csvcartimport'} {$report.processed}</li>
        <li>{l s='Items added/updated:' mod='csvcartimport'} {$report.added_or_updated}</li>
        <li>{l s='Items skipped:' mod='csvcartimport'} {$report.skipped}</li>
      </ul>

      {if $report.errors|count > 0}
        <h4>{l s='Errors' mod='csvcartimport'}</h4>
        <div class="table-responsive">
          <table class="table">
            <thead>
              <tr>
                <th>{l s='Row' mod='csvcartimport'}</th>
                <th>{l s='Reference' mod='csvcartimport'}</th>
                <th>{l s='Reason' mod='csvcartimport'}</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$report.errors item=e}
                <tr>
                  <td>{$e.row}</td>
                  <td>{$e.reference|escape:'html':'UTF-8'}</td>
                  <td>{$e.message|escape:'html':'UTF-8'}</td>
                </tr>
              {/foreach}
            </tbody>
          </table>
        </div>
      {/if}

      {* update cart icon quantity client‑side so header reflects the new total immediately *}
      <script type="text/javascript">
        (function() {
          var newCount = {$cart_products_count|default:0|intval};

          // update simple count span if present
          var qtyElem = document.querySelector('.cart-products-count');
          if (qtyElem) {
            qtyElem.textContent = '(' + newCount + ')';
            var parent = qtyElem.closest('.blockcart');
            if (parent) {
                parent.classList.toggle('active', newCount > 0);
                parent.classList.toggle('inactive', newCount === 0);
            }
          }

          // if the cart block supports a refresh url we can also re‑fetch it
          var block = document.querySelector('#_desktop_cart .blockcart');
          if (block && block.dataset && block.dataset.refreshUrl) {
            fetch(block.dataset.refreshUrl, { credentials: 'same-origin' })
              .then(function(r) { return r.text(); })
              .then(function(html) {
                var parser = new DOMParser();
                var doc = parser.parseFromString(html, 'text/html');
                var newBlock = doc.querySelector('#_desktop_cart .blockcart');
                if (newBlock) {
                  block.parentNode.replaceChild(newBlock, block);
                }
              })
              .catch(function() {
                // ignore errors – the manual count update above is usually enough
              });
          }
        })();
      </script>
    {/if}
  </div>
{/block}

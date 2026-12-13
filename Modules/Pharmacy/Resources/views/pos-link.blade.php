<script>
document.addEventListener('DOMContentLoaded', function () {
    var actions = document.querySelector('.clean-pos-actions');
    if (!actions || document.getElementById('pharmacy-pos-link')) return;
    var a = document.createElement('a'); a.id = 'pharmacy-pos-link'; a.className = 'clean-pos-action clean-pos-secondary';
    @php $pharmacySaleId = request()->route('po') ?: request()->route('pos'); @endphp
    a.href = @json(ctype_digit((string) $pharmacySaleId) ? route('pharmacy.sale', $pharmacySaleId) : route('pharmacy.index')); a.target = '_blank'; a.rel = 'noopener';
    a.title = 'Pharmacy dispensing records'; a.setAttribute('aria-label', a.title);
    var icon = document.createElement('i'); icon.className = 'fas fa-prescription-bottle-alt'; icon.setAttribute('aria-hidden', 'true');
    var text = document.createElement('span'); text.textContent = 'Pharmacy'; a.append(icon, text);
    var more = actions.querySelector('.clean-pos-more'); actions.insertBefore(a, more || null);
    if (!@json($view_data['can_dispense'] ?? false)) return;
    var saved = @json($view_data['directions'] ?? []);
    var basket = document.querySelector('#pos_table tbody');
    if (!basket) return;
    var modal = document.createElement('div'); modal.className = 'modal fade'; modal.id = 'pharmacy-pos-directions'; modal.tabIndex = -1;
    modal.innerHTML = '<div class="modal-dialog" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button><h4 class="modal-title">Patient directions</h4></div><div class="modal-body"><p id="pharmacy-pos-item"></p><label for="pharmacy-pos-text">Directions in plain language</label><textarea id="pharmacy-pos-text" class="form-control" rows="4" maxlength="2000" placeholder="Enter the pharmacist’s instructions"></textarea><p class="help-block">These directions are saved with the sale as unconfirmed. Review and confirm them in Pharmacy before printing a label.</p></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary" id="pharmacy-pos-save">Save directions</button></div></div></div>';
    document.body.appendChild(modal);
    var activeRow = null, textInput = modal.querySelector('#pharmacy-pos-text');
    function attachButtons() {
        basket.querySelectorAll('tr.product_row').forEach(function (row) {
            var copy = row.querySelector('.pos-cart-product-copy');
            if (!copy || copy.querySelector('.pharmacy-pos-direction')) return;
            var button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-default btn-xs pharmacy-pos-direction';
            button.textContent = 'Directions'; button.title = 'Add patient directions'; button.style.marginTop = '4px';
            button.addEventListener('click', function () {
                activeRow = row;
                var idField = row.querySelector('input[name$="[transaction_sell_lines_id]"]');
                var field = row.querySelector('input.pharmacy-pos-value');
                textInput.value = field ? field.value : (idField && saved[idField.value] || '');
                var name = row.querySelector('.pos-cart-product-name');
                modal.querySelector('#pharmacy-pos-item').textContent = name ? name.textContent.trim() : 'Item';
                jQuery(modal).modal('show');
            });
            copy.appendChild(button);
        });
    }
    modal.querySelector('#pharmacy-pos-save').addEventListener('click', function () {
        if (!activeRow || !basket.contains(activeRow)) { jQuery(modal).modal('hide'); return; }
        var index = activeRow.getAttribute('data-row_index');
        if (index === null || !/^\d+$/.test(index)) return;
        var field = activeRow.querySelector('input.pharmacy-pos-value');
        if (!field) { field = document.createElement('input'); field.type = 'hidden'; field.className = 'pharmacy-pos-value'; field.name = 'products[' + index + '][pharmacy_direction]'; (activeRow.querySelector('td') || activeRow).appendChild(field); }
        field.value = textInput.value;
        var button = activeRow.querySelector('.pharmacy-pos-direction');
        if (button) button.textContent = field.value.trim() ? 'Directions added' : 'Directions';
        jQuery(modal).modal('hide');
    });
    attachButtons();
    new MutationObserver(attachButtons).observe(basket, {childList: true, subtree: true});
});
</script>

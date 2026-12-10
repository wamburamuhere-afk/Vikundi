<?php
/**
 * includes/expense_edit_dialog.php — the "Edit" dialog for a Pending expense,
 * shared by the General Expenses, Expenses (Rambirambi) and Death Expenses pages.
 * Echoes one JS function, vkEditExpense(opts); the page passes the row it already
 * has, the endpoint and what to do after saving. The server re-checks everything
 * (includes/expense_edit.php).
 */
require_once __DIR__ . '/condolence_date.php';
?>
<script>
/**
 * opts: { url, id, date, amount, description, minDate (optional), descRequired, isSw, onDone }
 */
function vkEditExpense(opts) {
    const sw = !!opts.isSw;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const today = '<?= vk_condolence_today() ?>';
    const html = `
        <div class="text-start">
            <label class="form-label small fw-bold mb-1">${sw ? 'Tarehe' : 'Date'}</label>
            <input type="date" id="vkEdDate" class="form-control mb-3" value="${esc(opts.date)}" max="${today}" ${opts.minDate ? `min="${esc(opts.minDate)}"` : ''}>
            <label class="form-label small fw-bold mb-1">${sw ? 'Kiasi (TSh)' : 'Amount (TSh)'}</label>
            <input type="number" id="vkEdAmount" class="form-control mb-3" min="1" step="0.01" value="${esc(opts.amount)}">
            <label class="form-label small fw-bold mb-1">${sw ? 'Maelezo' : 'Description'}</label>
            <textarea id="vkEdDesc" class="form-control" rows="3" maxlength="2000">${esc(opts.description)}</textarea>
            <small class="text-muted d-block mt-2">${sw ? 'Inaweza kuhaririwa ikiwa bado inasubiri (Pending) tu.' : 'Only a Pending record can be edited.'}</small>
        </div>`;
    Swal.fire({
        title: sw ? 'Hariri Matumizi' : 'Edit Expense',
        html: html,
        showCancelButton: true,
        confirmButtonText: sw ? 'Hifadhi' : 'Save',
        cancelButtonText: sw ? 'Ghairi' : 'Cancel',
        focusConfirm: false,
        preConfirm: () => {
            const date = document.getElementById('vkEdDate').value;
            const amount = document.getElementById('vkEdAmount').value;
            const description = document.getElementById('vkEdDesc').value.trim();
            if (!date) { Swal.showValidationMessage(sw ? 'Weka tarehe.' : 'Enter the date.'); return false; }
            if (!(parseFloat(amount) > 0)) { Swal.showValidationMessage(sw ? 'Kiasi lazima kiwe zaidi ya sifuri.' : 'The amount must be more than zero.'); return false; }
            if (opts.descRequired && !description) { Swal.showValidationMessage(sw ? 'Weka maelezo.' : 'Enter a description.'); return false; }
            return $.post(opts.url, { expense_id: opts.id, expense_date: date, amount: amount, description: description }, null, 'json')
                .then(res => {
                    if (!res || !res.success) { Swal.showValidationMessage((res && res.message) || 'Error'); return false; }
                    return res;
                })
                .catch(() => { Swal.showValidationMessage('Server error'); return false; });
        }
    }).then(r => {
        if (r.isConfirmed && r.value) {
            Swal.fire({ icon: 'success', title: r.value.message, timer: 1300, showConfirmButton: false });
            if (typeof opts.onDone === 'function') opts.onDone();
        }
    });
}
</script>

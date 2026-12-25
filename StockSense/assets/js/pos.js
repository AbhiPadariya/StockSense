// pos.js - StockSense Point of Sale Interactivity & Real-time Calculations

document.addEventListener('DOMContentLoaded', function () {
  const itemsContainer = document.getElementById('posItemsBody');
  const addItemBtn = document.getElementById('addItemBtn');
  const discountInput = document.getElementById('discountPercent');
  const gstInput = document.getElementById('gstPercent');
  const subtotalEl = document.getElementById('posSubtotal');
  const discountAmountEl = document.getElementById('posDiscountAmount');
  const gstAmountEl = document.getElementById('posGstAmount');
  const grandTotalEl = document.getElementById('posGrandTotal');
  const grandTotalHidden = document.getElementById('grandTotalHidden');
  const subtotalHidden = document.getElementById('subtotalHidden');
  const discountAmountHidden = document.getElementById('discountAmountHidden');
  const gstAmountHidden = document.getElementById('gstAmountHidden');

  // Available Products Data injected into window.POS_PRODUCTS
  const products = window.POS_PRODUCTS || [];

  function calculateTotals() {
    let subtotal = 0;
    const rows = itemsContainer.querySelectorAll('.pos-item-row');

    rows.forEach(function (row) {
      const qtyInput = row.querySelector('.item-qty');
      const priceInput = row.querySelector('.item-price');
      const lineTotalEl = row.querySelector('.item-line-total');

      const qty = parseFloat(qtyInput.value) || 0;
      const price = parseFloat(priceInput.value) || 0;
      const lineTotal = qty * price;

      lineTotalEl.textContent = lineTotal.toFixed(2);
      subtotal += lineTotal;
    });

    const discPercent = parseFloat(discountInput.value) || 0;
    const gstPercent = parseFloat(gstInput.value) || 0;

    // Discount calculation
    const discountAmount = subtotal * (discPercent / 100);
    const taxableAmount = Math.max(0, subtotal - discountAmount);

    // GST calculation
    const gstAmount = taxableAmount * (gstPercent / 100);

    // Grand payable total
    const grandTotal = taxableAmount + gstAmount;

    // Update displays
    if (subtotalEl) subtotalEl.textContent = subtotal.toFixed(2);
    if (discountAmountEl) discountAmountEl.textContent = discountAmount.toFixed(2);
    if (gstAmountEl) gstAmountEl.textContent = gstAmount.toFixed(2);
    if (grandTotalEl) grandTotalEl.textContent = grandTotal.toFixed(2);

    // Update hidden fields for form submission
    if (subtotalHidden) subtotalHidden.value = subtotal.toFixed(2);
    if (discountAmountHidden) discountAmountHidden.value = discountAmount.toFixed(2);
    if (gstAmountHidden) gstAmountHidden.value = gstAmount.toFixed(2);
    if (grandTotalHidden) grandTotalHidden.value = grandTotal.toFixed(2);
  }

  function createItemRow(selectedProdId = null) {
    const row = document.createElement('tr');
    row.className = 'pos-item-row';

    let productOptions = '<option value="">-- Choose Product --</option>';
    products.forEach(function (p) {
      const isSelected = (selectedProdId && p.id == selectedProdId) ? 'selected' : '';
      const stockBadge = (p.stock_quantity <= 0) ? ' [OUT OF STOCK]' : ` (${p.stock_quantity} ${p.unit})`;
      productOptions += `<option value="${p.id}" data-price="${p.selling_price}" data-cost="${p.purchase_price}" data-unit="${p.unit}" data-stock="${p.stock_quantity}" ${isSelected}>${p.name} - SKU: ${p.sku}${stockBadge}</option>`;
    });

    row.innerHTML = `
      <td style="width: 45%;">
        <select name="items[product_id][]" class="form-control item-product-select" required>
          ${productOptions}
        </select>
        <div class="item-stock-hint form-text" style="font-size: 0.75rem; margin-top: 2px;"></div>
      </td>
      <td style="width: 20%;">
        <div class="input-group">
          <input type="number" step="0.01" min="0" name="items[price][]" class="form-control item-price" placeholder="0.00" required>
        </div>
      </td>
      <td style="width: 15%;">
        <div style="display: flex; align-items: center; gap: 4px;">
          <input type="number" step="0.01" min="0.01" name="items[quantity][]" class="form-control item-qty" value="1" required style="width: 75px;">
          <span class="item-unit-label" style="font-size: 0.75rem; color: #64748b;">pcs</span>
        </div>
      </td>
      <td class="text-right" style="width: 15%; font-weight: 600;">
        <span class="item-line-total">0.00</span>
      </td>
      <td class="text-center" style="width: 5%;">
        <button type="button" class="btn btn-secondary btn-sm remove-row-btn" style="color: var(--danger); padding: 2px 6px;" title="Remove Item">&times;</button>
      </td>
    `;

    // Hook events
    const prodSelect = row.querySelector('.item-product-select');
    const priceInput = row.querySelector('.item-price');
    const qtyInput = row.querySelector('.item-qty');
    const unitLabel = row.querySelector('.item-unit-label');
    const stockHint = row.querySelector('.item-stock-hint');
    const removeBtn = row.querySelector('.remove-row-btn');

    prodSelect.addEventListener('change', function () {
      const selectedOption = this.options[this.selectedIndex];
      if (selectedOption && selectedOption.value) {
        const price = parseFloat(selectedOption.getAttribute('data-price')) || 0;
        const unit = selectedOption.getAttribute('data-unit') || 'Piece';
        const stock = parseFloat(selectedOption.getAttribute('data-stock')) || 0;

        priceInput.value = price.toFixed(2);
        unitLabel.textContent = unit;

        if (stock <= 0) {
          stockHint.innerHTML = `<span style="color: var(--danger); font-weight: 600;">Out of Stock! (0 ${unit})</span>`;
        } else {
          stockHint.innerHTML = `<span style="color: #64748b;">Available: ${stock} ${unit}</span>`;
        }
      } else {
        priceInput.value = '';
        unitLabel.textContent = '';
        stockHint.innerHTML = '';
      }
      calculateTotals();
    });

    priceInput.addEventListener('input', calculateTotals);
    qtyInput.addEventListener('input', calculateTotals);

    removeBtn.addEventListener('click', function () {
      if (itemsContainer.querySelectorAll('.pos-item-row').length > 1) {
        row.remove();
        calculateTotals();
      } else {
        alert('Sale must contain at least one product item.');
      }
    });

    itemsContainer.appendChild(row);

    if (selectedProdId) {
      prodSelect.dispatchEvent(new Event('change'));
    }
  }

  if (addItemBtn) {
    addItemBtn.addEventListener('click', function () {
      createItemRow();
    });
  }

  if (discountInput) discountInput.addEventListener('input', calculateTotals);
  if (gstInput) gstInput.addEventListener('change', calculateTotals);
  if (gstInput) gstInput.addEventListener('input', calculateTotals);

  // Initial Item Row
  if (itemsContainer && itemsContainer.children.length === 0) {
    createItemRow();
  }

  // Customer Mobile Number Auto-lookup
  const customerPhoneInput = document.getElementById('customerPhone');
  const customerNameInput = document.getElementById('customerName');
  const customerEmailInput = document.getElementById('customerEmail');
  const customerAddressInput = document.getElementById('customerAddress');
  const customerLookupBadge = document.getElementById('customerLookupBadge');

  let lookupTimeout = null;

  if (customerPhoneInput) {
    customerPhoneInput.addEventListener('input', function () {
      clearTimeout(lookupTimeout);
      const phone = this.value.trim();

      if (phone.length >= 7) {
        lookupTimeout = setTimeout(() => {
          fetch(window.BASE_URL + '/api/customer_lookup.php?phone=' + encodeURIComponent(phone))
            .then(res => res.json())
            .then(data => {
              if (data && data.found && data.customer) {
                customerNameInput.value = data.customer.name || '';
                if (customerEmailInput) customerEmailInput.value = data.customer.email || '';
                if (customerAddressInput) customerAddressInput.value = data.customer.address || '';
                if (customerLookupBadge) {
                  customerLookupBadge.innerHTML = '<span class="badge badge-success">Existing Customer Found</span>';
                }
              } else {
                if (customerLookupBadge) {
                  customerLookupBadge.innerHTML = '<span class="badge badge-info">New Customer (Will be saved on sale)</span>';
                }
              }
            })
            .catch(err => console.error('Lookup failed', err));
        }, 300);
      } else {
        if (customerLookupBadge) customerLookupBadge.innerHTML = '';
      }
    });
  }

  // POS Form Submit Validation
  const posForm = document.getElementById('posForm');
  if (posForm) {
    posForm.addEventListener('submit', function (e) {
      const rows = itemsContainer.querySelectorAll('.pos-item-row');
      let valid = true;
      let hasItem = false;

      rows.forEach(function (row) {
        const prod = row.querySelector('.item-product-select').value;
        const qty = parseFloat(row.querySelector('.item-qty').value) || 0;
        if (prod && qty > 0) {
          hasItem = true;
        }
      });

      if (!hasItem) {
        e.preventDefault();
        alert('Please select at least one product with quantity greater than zero.');
        valid = false;
      }

      const totalVal = parseFloat(grandTotalHidden.value) || 0;
      if (totalVal < 0) {
        e.preventDefault();
        alert('Total payable amount cannot be negative.');
        valid = false;
      }
    });
  }
});


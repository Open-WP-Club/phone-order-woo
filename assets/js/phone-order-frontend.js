/**
 * Phone Order Frontend Script
 * Simple vanilla JS without Interactivity API
 */
(function() {
	'use strict';

	document.addEventListener('DOMContentLoaded', function() {
		initPhoneOrderForms();
	});

	function initPhoneOrderForms() {
		var forms = document.querySelectorAll('#woo-phone-order-form');

		forms.forEach(function(form) {
			var button = form.querySelector('.woo-phone-order__submit-button');
			var input = form.querySelector('.woo-phone-order__phone-input');
			var messageEl = form.querySelector('.woo-phone-order__message');
			var productId = form.dataset.productId;

			if (!button || !input) return;

			button.addEventListener('click', function(e) {
				e.preventDefault();
				e.stopPropagation();

				var phone = input.value.trim();

				// Validate - empty phone
				if (!phone) {
					showMessage(messageEl, wooPhoneOrderParams.i18n.emptyPhone, 'error');
					return;
				}

				// Disable button
				button.disabled = true;
				var originalText = button.textContent;
				button.textContent = wooPhoneOrderParams.i18n.submitting;

				// Send AJAX
				var formData = new FormData();
				formData.append('action', 'wc_phone_order_submit');
				formData.append('phone', phone);
				formData.append('product_id', productId);
				formData.append('nonce', wooPhoneOrderParams.nonce);
				appendVariation(formData, productId);

				fetch(wooPhoneOrderParams.ajaxUrl, {
					method: 'POST',
					body: formData
				})
				.then(function(response) {
					return response.json();
				})
				.then(function(data) {
					if (data.success) {
						showMessage(messageEl, data.data.message || wooPhoneOrderParams.i18n.success, 'success');
						input.value = '';
					} else {
						showMessage(messageEl, data.data.message || wooPhoneOrderParams.i18n.error, 'error');
					}
				})
				.catch(function(error) {
					console.error('Phone Order Error:', error);
					showMessage(messageEl, wooPhoneOrderParams.i18n.error, 'error');
				})
				.finally(function() {
					button.disabled = false;
					button.textContent = originalText;
				});
			});
		});
	}

	/**
	 * Add the variation chosen in the product's add-to-cart form, so a
	 * variable product is ordered in the chosen size, colour, etc.
	 */
	function appendVariation(formData, productId) {
		var cart = document.querySelector('form.variations_form[data-product_id="' + productId + '"]');
		if (!cart) return;
		var variation = cart.querySelector('input[name="variation_id"]');
		if (variation && variation.value) {
			formData.append('variation_id', variation.value);
		}
		cart.querySelectorAll('[name^="attribute_"]').forEach(function(field) {
			formData.append(field.name, field.value);
		});
	}

	function showMessage(el, message, type) {
		if (!el) return;

		el.textContent = message;
		el.style.display = 'block';
		el.classList.remove('success', 'error');
		el.classList.add(type);
	}
})();

(function () {
	var cfg = window.sidrenaDashWidget;
	var root = document.getElementById("sidrena_cijena_dashboard");

	if (!root || !cfg) {
		return;
	}

	var form = root.querySelector(".sidrena-dw-form");
	var notice = root.querySelector(".sidrena-dw-notice");

	function showError(text) {
		if (!notice) {
			return;
		}
		notice.hidden = false;
		notice.textContent = text;
	}

	function parse(response) {
		return response.text().then(function (text) {
			try {
				return JSON.parse(text);
			} catch (err) {
				return null;
			}
		});
	}

	if (form) {
		form.addEventListener("submit", function (event) {
			event.preventDefault();

			var consent = form.querySelector('input[name="consent"]');
			var email = form.querySelector('input[name="email"]');
			var button = form.querySelector(".sidrena-dw-submit");

			if (!consent || !consent.checked) {
				showError(cfg.i18n.consent);
				return;
			}

			if (!email || !email.value || email.value.indexOf("@") < 1) {
				showError(cfg.i18n.email);
				return;
			}

			if (notice) {
				notice.hidden = true;
				notice.textContent = "";
			}

			var label = button ? button.textContent : "";
			if (button) {
				button.disabled = true;
				button.textContent = cfg.i18n.sending;
			}

			fetch(cfg.ajaxUrl, {
				method: "POST",
				credentials: "same-origin",
				body: new FormData(form)
			})
				.then(parse)
				.then(function (payload) {
					if (payload && payload.success && payload.data && payload.data.message) {
						var box = form.closest(".sidrena-dw-news");
						var thanks = document.createElement("p");
						thanks.className = "sidrena-dw-thanks";
						thanks.textContent = payload.data.message;
						if (!box) {
							return;
						}
						while (box.firstChild) {
							box.removeChild(box.firstChild);
						}
						box.appendChild(thanks);
						return;
					}

					var message = cfg.i18n.error;
					if (payload && payload.data && payload.data.message) {
						message = payload.data.message;
					}
					showError(message);
					if (button) {
						button.disabled = false;
						button.textContent = label;
					}
				})
				.catch(function () {
					showError(cfg.i18n.error);
					if (button) {
						button.disabled = false;
						button.textContent = label;
					}
				});
		});
	}

	var dismiss = root.querySelector(".sidrena-dw-dismiss");
	if (!dismiss) {
		return;
	}

	dismiss.addEventListener("click", function (event) {
		event.preventDefault();

		var data = new FormData();
		data.append("action", cfg.dismissAction);
		data.append(cfg.nonceName, cfg.nonce);
		dismiss.disabled = true;

		fetch(cfg.ajaxUrl, {
			method: "POST",
			credentials: "same-origin",
			body: data
		})
			.then(parse)
			.then(function (payload) {
				if (payload && payload.success) {
					var box = dismiss.closest(".sidrena-dw-news");
					if (box && box.parentNode) {
						box.parentNode.removeChild(box);
					}
					return;
				}
				dismiss.disabled = false;
				showError(cfg.i18n.error);
			})
			.catch(function () {
				dismiss.disabled = false;
				showError(cfg.i18n.error);
			});
	});
})();

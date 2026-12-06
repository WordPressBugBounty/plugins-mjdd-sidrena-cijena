(function ($) {
	function toggleCard($card) {
		var show = $card.find(".sidrena-najniza-admin__oblik").val() === "kvarljivo";
		var $row = $card.find(".sidrena-najniza-admin__use-by");
		if (show) {
			$row.removeAttr("hidden");
		} else {
			$row.attr("hidden", "hidden");
		}
	}

	function bindCards() {
		$(".sidrena-najniza-admin").each(function () {
			toggleCard($(this));
		});
	}

	$(document).on("change", ".sidrena-najniza-admin__oblik", function () {
		toggleCard($(this).closest(".sidrena-najniza-admin"));
	});

	$(bindCards);
	$(document.body).on("woocommerce_variations_loaded woocommerce_variations_added", bindCards);

	if (typeof sidrenaNajnizaAdmin === "undefined") {
		return;
	}

	var cfg = sidrenaNajnizaAdmin;
	var $buttons = $(".sidrena-najniza-admin__import");
	var $progress = $("#sidrena-najniza-import-progress");
	var $bar = $progress.find(".sidrena-cijena-progress__bar");
	var $text = $progress.find(".sidrena-cijena-progress__text");
	var $result = $("#sidrena-najniza-import-result");
	var running = false;

	function fill(template, read, inserted, skipped) {
		return String(template || "")
			.replace("%1$s", String(read))
			.replace("%2$s", String(inserted))
			.replace("%3$s", String(skipped));
	}

	function reasonText(reasons) {
		var parts = [];
		var labels = cfg.reasons || {};
		$.each(reasons || {}, function (key, count) {
			var label = labels[key] || key;
			parts.push(label + ": " + count);
		});
		return parts.join(", ");
	}

	function restoreButtons() {
		$buttons.each(function () {
			var on = String($(this).attr("data-available")) === "1";
			$(this).prop("disabled", !on);
		});
	}

	$buttons.on("click", function () {
		if (running) {
			return;
		}

		var $btn = $(this);
		var source = $btn.attr("data-source");
		var dry = String($btn.attr("data-dry")) === "1";
		var total = parseInt($btn.attr("data-total"), 10) || 0;
		var offset = 0;
		var totals = { read: 0, inserted: 0, skipped: 0, reasons: {} };

		running = true;
		$buttons.prop("disabled", true);
		$result.attr("hidden", "hidden").empty();
		$progress.removeAttr("hidden");
		$bar.css("width", "0%");
		$text.text(dry ? cfg.i18n.dryRunning : cfg.i18n.running);

		function addReasons(batch) {
			$.each(batch || {}, function (key, count) {
				totals.reasons[key] = (totals.reasons[key] || 0) + (parseInt(count, 10) || 0);
			});
		}

		function showDone() {
			var head = dry ? cfg.i18n.dryDone : cfg.i18n.done;
			var line = fill(head, totals.read, totals.inserted, totals.skipped);
			var extra = reasonText(totals.reasons);
			if (extra) {
				line += " " + extra;
			}
			$bar.css("width", "100%");
			$result.removeAttr("hidden").text(line);
			running = false;
			restoreButtons();
		}

		function fail() {
			running = false;
			restoreButtons();
			$result.removeAttr("hidden").text(cfg.i18n.error);
		}

		function step() {
			$.ajax({
				url: cfg.ajaxUrl,
				method: "POST",
				timeout: 90000,
				data: {
					action: "sidrena_najniza_import",
					nonce: cfg.nonce,
					source: source,
					dry_run: dry ? "1" : "0",
					offset: offset,
				},
			})
				.done(function (response) {
					if (!response || !response.success || !response.data) {
						fail();
						return;
					}

					var data = response.data;
					totals.read += parseInt(data.read, 10) || 0;
					totals.inserted += parseInt(data.inserted, 10) || 0;
					totals.skipped += parseInt(data.skipped, 10) || 0;
					addReasons(data.reasons);
					offset = parseInt(data.next_offset, 10);
					if (isNaN(offset)) {
						offset = 0;
					}

					var percent = data.done ? 100 : 0;
					if (!data.done && total > 0) {
						percent = Math.max(0, Math.min(95, Math.round((offset / total) * 100)));
					}
					$bar.css("width", percent + "%");
					$text.text(fill(cfg.i18n.progress, totals.read, totals.inserted, totals.skipped));

					if (data.done) {
						showDone();
						return;
					}

					step();
				})
				.fail(fail);
		}

		step();
	});
})(jQuery);

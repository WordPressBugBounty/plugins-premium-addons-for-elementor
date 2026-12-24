/* global PremiumSettings, elementor, elementorCommon, $e */
(function ($) {
	var config = window.PremiumHeaderFooterPublish;

	if (!config || !window.$e || !$e.modules || !$e.modules.hookData) {
		return;
	}

	var strings = config.strings,
		format = window.PremiumHeaderFooterRules.format,
		rules = window.PremiumHeaderFooterRules.create(
			config,
			strings,
			getChosenTitle,
		),
		RULES = "pa_rules",
		REPLACE = "pa_replace",
		SAVE_COMMAND = "document/save/save",
		SEARCH_CONTROL = "premium-header-footer-search",
		CHECK_DELAY = 400,
		// A translation shows where its original shows, so it has no rules or overlaps of its own.
		isTranslation = !!config.inheritedPlaces,
		savedRowsKey = null,
		$openDialog = null,
		uid = 0;

	function getDocument() {
		return elementor.documents.getCurrent();
	}

	function isItemDocument(document) {
		return (
			!!document &&
			config.types.indexOf(document.config.type) > -1 &&
			document.id === config.itemId
		);
	}

	function getTitle(document) {
		return document.container.settings.get("post_title") || "";
	}

	function readRows(document) {
		return document.container.settings.get(RULES).map(function (model) {
			return {
				list: model.get("list") || config.lists[0],
				place: model.get("place") || config.entireSite,
				ids: (model.get("ids") || []).map(String),
			};
		});
	}

	function rowsKey(rows) {
		return JSON.stringify(rows);
	}

	function hasWidget(elements) {
		return elements.some(function (model) {
			return (
				"widget" === model.get("elType") ||
				hasWidget(model.get("elements") || [])
			);
		});
	}

	function withoutEndPunctuation(text) {
		return String(text).replace(/[.\s]+$/, "");
	}

	function isSignedOut(xhr) {
		return (
			[401, 403].indexOf(xhr.status) > -1 ||
			["0", "-1"].indexOf(String(xhr.responseText).trim()) > -1
		);
	}

	// Elementor rejects a refused save with the server's text, and a failed request with the request itself.
	function describeFailure(error) {
		if ("string" === typeof error) {
			return withoutEndPunctuation(error);
		}

		if (!error || !error.readyState || 0 === error.status) {
			return strings.connection;
		}

		if (isSignedOut(error)) {
			return strings.signedOut;
		}

		return withoutEndPunctuation(
			(error.responseJSON && "string" === typeof error.responseJSON.data
				? error.responseJSON.data
				: "") || error.statusText,
		);
	}

	// The settings rows' control keeps one list of chosen names per place, so the dialog and the rows name each other's picks.
	function getPlaceTitles(place) {
		return elementor
			.getControlView(SEARCH_CONTROL)
			.prototype.getPlaceTitles.call({
				getPlace: function () {
					return place;
				},
			});
	}

	function getChosenTitle(place, id) {
		return getPlaceTitles(place)[id] || "#" + id;
	}

	function getSearchAjax(row) {
		var search = PremiumSettings.header_footer;

		return {
			url: PremiumSettings.ajaxurl,
			type: "POST",
			dataType: "json",
			delay: 250,
			data: function (params) {
				var place = rules.splitPlace(row.place);

				return {
					action: search.action,
					security: search.nonce,
					type: place.type,
					subtype: place.subtype,
					search: params.term || "",
					page: params.page || 1,
				};
			},
			processResults: function (response) {
				return {
					results: response.data.items.map(function (item) {
						return {
							id: String(item.id),
							text: item.title || "#" + item.id,
						};
					}),
					pagination: { more: response.data.more },
				};
			},
		};
	}

	function checkOverlaps(rows) {
		return $.post(config.ajaxurl, {
			action: config.action,
			security: config.nonce,
			item: String(config.itemId),
			rows: JSON.stringify(rows),
		}).then(
			function (response) {
				return response.success
					? response.data.overlaps
					: $.Deferred().reject(response.data).promise();
			},
			function (xhr) {
				return $.Deferred()
					.reject(xhr.responseJSON && xhr.responseJSON.data)
					.promise();
			},
		);
	}

	// Writes the dialog's rows into the same settings rows the panel shows, through Elementor's repeater commands.
	function applyRows(document, rows) {
		var container = document.container,
			collection = container.settings.get(RULES),
			index;

		if (rowsKey(readRows(document)) === rowsKey(rows)) {
			return;
		}

		for (index = collection.length - 1; index >= 0; index--) {
			$e.run("document/repeater/remove", {
				container: container,
				name: RULES,
				index: index,
			});
		}

		rows.forEach(function (row) {
			$e.run("document/repeater/insert", {
				container: container,
				name: RULES,
				model: {
					_id: elementorCommon.helpers.getUniqueId(),
					list: row.list,
					place: row.place,
					ids: row.ids.slice(),
				},
			});
		});
	}

	function runSave(args, replaceIds) {
		var document = args.document || getDocument(),
			wasLive = "publish" === document.container.settings.get("post_status"),
			settings = document.container.settings;

		// Set on the model only: it is sent once with this save and never kept in the page settings.
		settings.set(REPLACE, (replaceIds || []).join(","));

		return Promise.resolve(
			$e.internal(SAVE_COMMAND, $.extend({}, args, { paChecked: true })),
		).then(
			function (result) {
				settings.set(REPLACE, "");

				if (false === result) {
					throw result;
				}

				savedRowsKey = rowsKey(readRows(document));
				config.preselect = false;
				showPublished(document, wasLive);

				return result;
			},
			function (error) {
				settings.set(REPLACE, "");

				throw error;
			},
		);
	}

	// Elementor already shows why a save was refused.
	function keepRefusalToElementor() {}

	function focusDialog($dialog) {
		if (!$.contains($dialog.get(0), window.document.activeElement)) {
			$dialog
				.find("select")
				.add($dialog.find(".pa-hf-btn-primary"))
				.first()
				.trigger("focus");
		}
	}

	function onPublish(args, opener) {
		var document, rows, isLive;

		if ($openDialog) {
			focusDialog($openDialog);
			return;
		}

		document = args.document || getDocument();
		rows = readRows(document);
		isLive = "publish" === document.container.settings.get("post_status");

		if (!isLive) {
			openDialog(document, args, false, opener);
			return;
		}

		// Update publishes with no dialog unless a blocking check fails.
		if (isTranslation) {
			runSave(args).catch(keepRefusalToElementor);
		} else if (!rules.hasShowRow(rows)) {
			openDialog(document, args, true, opener);
		} else if (rowsKey(rows) === savedRowsKey) {
			runSave(args).catch(keepRefusalToElementor);
		} else {
			checkOverlaps(rows).then(
				function (overlaps) {
					if (overlaps.length) {
						openDialog(document, args, true, opener);
					} else {
						runSave(args).catch(keepRefusalToElementor);
					}
				},
				function () {
					runSave(args).catch(keepRefusalToElementor);
				},
			);
		}
	}

	function el(tag, attributes, text) {
		var $node = $("<" + tag + ">", attributes || {});

		if (undefined !== text) {
			$node.text(text);
		}

		return $node;
	}

	function openDialog(document, saveArgs, isUpdate, opener) {
		var rows = readRows(document),
			isEmpty = !hasWidget(document.container.model.get("elements")),
			replaceIds = [],
			overlaps = [],
			pendingCheck = null,
			checkTimer = null,
			id = "pa-hf-publish-" + ++uid,
			$overlay,
			$dialog,
			$rows,
			rowsEditor,
			$error,
			$failure,
			$summary,
			$before,
			$conflicts,
			$announce,
			$publish,
			$whereItShows,
			isBusy = false;

		// Only the first publish of an item that never had rules.
		if (!isUpdate && !rows.length && config.preselect) {
			rows = [{ list: config.lists[0], place: config.entireSite, ids: [] }];
		}

		function announce(text) {
			$announce.text("");
			window.setTimeout(function () {
				$announce.text(text);
			}, 50);
		}

		function showError(text) {
			$error.text(text).prop("hidden", !text);
		}

		function renderSearch(row, rowId) {
			var $field = el("div", { class: "pa-hf-field pa-hf-search" }),
				$select = el("select", { id: rowId + "-ids", multiple: true });

			row.ids.forEach(function (chosenId) {
				$select.append(
					el(
						"option",
						{ value: chosenId, selected: true },
						getChosenTitle(row.place, chosenId),
					),
				);
			});

			$field.append(
				el(
					"label",
					{ for: rowId + "-ids", id: rowId + "-ids-label" },
					strings.chosenItems,
				),
				$select,
			);

			window.setTimeout(function () {
				$select
					.select2({
						dropdownParent: $dialog,
						width: "100%",
						minimumInputLength: 0,
						ajax: getSearchAjax(row),
					})
					// Not select2:select: it fires after "change", so the summary would name the item by its ID.
					.on("select2:selecting", function (event) {
						var item = event.params.args.data;

						getPlaceTitles(row.place)[item.id] = item.text;
					})
					.on("change", function () {
						row.ids = ($select.val() || []).map(String);
						onRowsChange();
					});

				$field
					.find(".select2-search__field")
					.attr("aria-labelledby", rowId + "-ids-label");
			});

			return $field.get(0);
		}

		function destroySearches() {
			$rows.find("select").each(function () {
				if ($(this).data("select2")) {
					$(this).select2("destroy");
				}
			});
		}

		function onRowsChange() {
			$summary.text(rules.summarize(rows));

			if (rules.hasShowRow(rows)) {
				showError("");
			}

			window.clearTimeout(checkTimer);
			checkTimer = window.setTimeout(runCheck, CHECK_DELAY);
		}

		function runCheck() {
			var key = rowsKey(rows);

			if (isTranslation || !rules.hasShowRow(rows)) {
				overlaps = [];
				renderBefore();
				pendingCheck = null;
				return;
			}

			pendingCheck = checkOverlaps(rows).then(
				function (found) {
					if (key === rowsKey(rows)) {
						overlaps = found;
						replaceIds = replaceIds.filter(function (replaceId) {
							return found.some(function (overlap) {
								return overlap.id === replaceId;
							});
						});
						renderBefore();
					}
				},
				function (message) {
					showError(
						"string" === typeof message ? message : strings.checkFailed,
					);
				},
			);
		}

		function renderOverlap(overlap) {
			var isReplaced = replaceIds.indexOf(overlap.id) > -1,
				$note = el("div", {
					class:
						"pa-hf-note " + (isReplaced ? "pa-hf-note-ok" : "pa-hf-note-bad"),
				});

			$note.append(
				el("strong", {}, rules.describeOverlap(overlap)),
				el("br"),
				window.document.createTextNode(
					format(strings.overlapDetail, overlap.title),
				),
			);

			if (isReplaced) {
				$note.append(el("p", {}, format(strings.willReplace, overlap.title)));
			} else {
				$note.append(
					el(
						"button",
						{ type: "button", class: "pa-hf-btn" },
						strings.replace,
					).on("click", function () {
						replaceIds.push(overlap.id);
						renderBefore();
						announce(format(strings.willReplace, overlap.title));
						$publish.trigger("focus");
					}),
				);
			}

			return $note;
		}

		function renderBefore() {
			var advisories = isUpdate ? [] : config.advisories;

			if (!isUpdate && isEmpty) {
				advisories = advisories.concat(strings.empty);
			}

			$conflicts.empty();
			overlaps.forEach(function (overlap) {
				$conflicts.append(renderOverlap(overlap));
			});

			advisories.forEach(function (text) {
				$conflicts.append(
					el(
						"p",
						{ class: "pa-hf-note pa-hf-note-warn", role: "status" },
						text,
					),
				);
			});

			$before.prop("hidden", !overlaps.length && !advisories.length);

			if (overlaps.some(isLeft)) {
				announce(strings.overlapSr);
			} else if (strings.overlapLeft === $error.text()) {
				showError("");
			}
		}

		function isLeft(overlap) {
			return replaceIds.indexOf(overlap.id) < 0;
		}

		function setBusy(busy) {
			isBusy = busy;
			$dialog.attr("aria-busy", busy ? "true" : "false");
			$dialog.find(".pa-hf-footer button").prop("disabled", busy);
		}

		function publish() {
			if (isBusy) {
				return;
			}

			window.clearTimeout(checkTimer);

			if (!isTranslation && !rules.hasShowRow(rows)) {
				showError(strings.noPlace);
				announce(strings.noPlaceSr);
				$rows.find("select").first().trigger("focus");
				return;
			}

			setBusy(true);
			showFailure("");
			runCheck();
			$.when(pendingCheck).always(function () {
				if (overlaps.some(isLeft)) {
					setBusy(false);
					showError(strings.overlapLeft);
					announce(strings.overlapLeft);
					return;
				}

				if (!isTranslation) {
					applyRows(document, rows);
				}

				runSave(saveArgs, replaceIds).then(
					function () {
						close(false);
					},
					function (error) {
						explainFailure(error).then(function (reason) {
							setBusy(false);
							showFailure(reason);
						});
					},
				);
			});
		}

		// A refusal that a new overlap explains names that overlap and offers Replace again.
		function explainFailure(error) {
			if ("string" !== typeof error) {
				return $.Deferred().resolve(describeFailure(error)).promise();
			}

			return checkOverlaps(rows).then(
				function (found) {
					overlaps = found;
					renderBefore();

					return overlaps.some(isLeft)
						? strings.overlapReason
						: describeFailure(error);
				},
				function () {
					return describeFailure(error);
				},
			);
		}

		function showFailure(reason) {
			$failure
				.find(".pa-hf-failure-text")
				.text(
					reason
						? format(
								isUpdate ? strings.updateFailed : strings.publishFailed,
								reason,
							)
						: "",
				);
			$failure.prop("hidden", !reason);
		}

		function saveDraft() {
			if (!isTranslation) {
				applyRows(document, rows);
			}

			close(true);
			$e.run("document/save/draft");
		}

		function close(keepFocusOnEditor) {
			window.clearTimeout(checkTimer);
			destroySearches();
			$overlay.remove();
			$openDialog = null;
			$(window.document).off("keydown." + id);

			if (!keepFocusOnEditor) {
				focusOpener(opener);
			}
		}

		function trapFocus(event) {
			var $focusable, first, last;

			if (
				"Escape" === event.key &&
				!$dialog.find(".select2-container--open").length
			) {
				// Elementor's own Esc shortcut, on the window, would move focus to its widget search.
				event.preventDefault();
				event.stopPropagation();
				close(false);
				return;
			}

			if ("Tab" !== event.key) {
				return;
			}

			$focusable = $dialog
				.find("button, select, input, a[href], [tabindex]:not([tabindex='-1'])")
				.filter(":visible:not(:disabled)");
			first = $focusable.get(0);
			last = $focusable.get($focusable.length - 1);

			if (event.shiftKey && window.document.activeElement === first) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && window.document.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		}

		$rows = el("div", { class: "pa-hf-rules" });
		rowsEditor = rules.createRowsEditor({
			id: id,
			rows: rows,
			box: $rows.get(0),
			classes: {
				row: "pa-hf-rule",
				field: "pa-hf-field",
				remove: "pa-hf-btn pa-hf-remove",
				add: "pa-hf-btn pa-hf-add",
			},
			renderPicker: renderSearch,
			pickerLast: true,
			beforeClear: destroySearches,
			onChange: onRowsChange,
			focusOnRemove: function () {
				rowsEditor.addButton.focus();
			},
		});
		$error = el("p", { class: "pa-hf-error", id: id + "-error", hidden: true });
		$failure = el("div", { class: "pa-hf-failure", hidden: true }).append(
			el("p", { class: "pa-hf-error pa-hf-failure-text", role: "alert" }),
			el("button", { type: "button", class: "pa-hf-btn" }, strings.tryAgain).on(
				"click",
				publish,
			),
		);
		$summary = el("p", { class: "pa-hf-summary", "aria-live": "polite" });
		$conflicts = el("div", { class: "pa-hf-notes" });
		$before = el("section", {
			class: "pa-hf-before",
			"aria-labelledby": id + "-before",
			hidden: true,
		}).append(
			el(
				"h3",
				{ id: id + "-before" },
				isUpdate ? strings.beforeUpdate : strings.beforePublish,
			),
			$conflicts,
		);
		$announce = el("div", {
			class: "pa-hf-sr",
			role: "status",
			"aria-live": "polite",
		});
		$publish = el(
			"button",
			{ type: "button", class: "pa-hf-btn pa-hf-btn-primary" },
			isUpdate ? strings.update : strings.publish,
		).on("click", publish);
		$whereItShows = isTranslation
			? [el("p", { class: "pa-hf-inherited" }, config.inheritedPlaces)]
			: [$rows, rowsEditor.addButton, $error, $summary];

		$dialog = el("div", {
			class: "pa-hf-dialog",
			role: "dialog",
			"aria-modal": "true",
			"aria-labelledby": id + "-title",
		}).append(
			el("div", { class: "pa-hf-header" }).append(
				el("div").append(
					el(
						"h2",
						{ id: id + "-title" },
						format(
							isUpdate ? strings.updateTitle : strings.title,
							getTitle(document),
						),
					),
					// A live item is no draft, so the draft line would be wrong.
					isUpdate
						? null
						: el(
								"p",
								{ id: id + "-subtitle", class: "pa-hf-muted" },
								strings.subtitle,
							),
				),
				el(
					"button",
					{
						type: "button",
						class: "pa-hf-btn pa-hf-close",
						"aria-label": strings.close,
					},
					"×",
				).on("click", function () {
					close(false);
				}),
			),
			el("div", { class: "pa-hf-body" }).append(
				el("h3", {}, strings.whereItShows),
				$whereItShows,
				$before,
			),
			el("div", { class: "pa-hf-footer" }).append(
				$failure,
				el(
					"button",
					{ type: "button", class: "pa-hf-btn" },
					strings.saveDraft,
				).on("click", saveDraft),
				$publish,
			),
			$announce,
		);

		$rows.attr("aria-describedby", id + "-error");

		if (!isUpdate) {
			$dialog.attr("aria-describedby", id + "-subtitle");
		}
		$overlay = el("div", { class: "pa-hf-overlay" })
			.append($dialog)
			.appendTo("body");
		$openDialog = $dialog.data("close", close);
		$(window.document).on("keydown." + id, trapFocus);

		if (!isTranslation) {
			rowsEditor.render();
			$summary.text(rules.summarize(rows));
		}

		renderBefore();
		runCheck();

		if (isUpdate && !isTranslation && !rules.hasShowRow(rows)) {
			showError(strings.noPlace);
		}

		focusDialog($dialog);
	}

	// Wait a tick, so Elementor has re-enabled its Publish button before it takes focus back.
	function focusOpener(opener) {
		window.setTimeout(function () {
			if (opener && opener.isConnected && opener.focus) {
				opener.focus();
			}
		});
	}

	// Elementor marks the save as running before it asks this hook, and as done only when the command ends. A
	// save this hook stops never ends, so Elementor's Publish button would stay busy and ignore clicks.
	function endStoppedSave(args) {
		window.setTimeout(function () {
			window.dispatchEvent(
				new CustomEvent("elementor/commands/run/after", {
					detail: { command: SAVE_COMMAND, args: args },
				}),
			);
		});
	}

	function showStoppedPublish(args) {
		var document = args.document || getDocument(),
			isLive =
				!!document &&
				"publish" === document.container.settings.get("post_status");

		// A dialog that broke while it was drawn would otherwise stay open and block the next Publish.
		if ($openDialog) {
			$openDialog.data("close")(true);
		}

		elementor.notifications.showToast({
			message: format(
				isLive ? strings.updateFailed : strings.publishFailed,
				strings.unexpected,
			),
		});
	}

	// Elementor renews its preview address with each save: the first page the saved rules match. Without the
	// preview's own arguments it opens that page as visitors see it.
	function getViewUrl(document) {
		var url = new URL(document.config.urls.wp_preview || config.viewUrl);

		config.previewArgs.forEach(function (name) {
			url.searchParams.delete(name);
		});

		return url.href;
	}

	// The published message always has the cache line.
	function showPublished(document, wasLive) {
		var $toast = $(".pa-hf-toast");

		if (!$toast.length) {
			$toast = el("div", { class: "pa-hf-toast", role: "status" }).appendTo(
				"body",
			);
		}

		$toast.empty().append(
			el("p").append(
				el(
					"strong",
					{},
					format(
						wasLive ? strings.isUpdated : strings.isLive,
						getTitle(document),
					),
				),
				" " +
					(isTranslation
						? config.inheritedPlaces
						: rules.summarize(readRows(document))) +
					" ",
				el(
					"a",
					{
						href: getViewUrl(document),
						target: "_blank",
						rel: "noopener",
						class: "pa-hf-link",
					},
					strings.view,
				),
				" ",
				el(
					"button",
					{ type: "button", class: "pa-hf-link" },
					strings.dismiss,
				).on("click", function () {
					$toast.remove();
				}),
			),
			el("p", { class: "pa-hf-muted" }, strings.cacheLine),
		);
	}

	// The live summary sentence under the settings rows.
	function updatePanelSummaries() {
		var document = getDocument(),
			text;

		if (!isItemDocument(document)) {
			return;
		}

		text = rules.summarize(readRows(document));

		$("#elementor-panel .pa-hf-summary").each(function () {
			if (this.textContent !== text) {
				this.textContent = text;
			}
		});
	}

	function watchPanelSummary(document) {
		var panel = window.document.getElementById("elementor-panel");

		// Wait a tick, so a title chosen in the search is known before the sentence names it.
		document.container.settings
			.get(RULES)
			.on("add remove reset change", function () {
				window.setTimeout(updatePanelSummaries);
			});

		if (panel && window.MutationObserver) {
			new MutationObserver(updatePanelSummaries).observe(panel, {
				childList: true,
				subtree: true,
			});
		}
	}

	class PublishHook extends $e.modules.hookData.Dependency {
		getCommand() {
			return SAVE_COMMAND;
		}

		getId() {
			return "premium-header-footer-publish";
		}

		getConditions(args) {
			if ("publish" !== args.status || args.paChecked) {
				return false;
			}

			// Elementor saves anyway when a hook throws, so an error here must still stop the publish.
			try {
				return isItemDocument(args.document || getDocument());
			} catch (error) {
				return true;
			}
		}

		apply(args) {
			try {
				onPublish(args, window.document.activeElement);
			} catch (error) {
				showStoppedPublish(args);
			}

			endStoppedSave(args);

			return false;
		}
	}

	function onDocumentLoaded(document) {
		if (isItemDocument(document) && null === savedRowsKey) {
			savedRowsKey = rowsKey(readRows(document));
			watchPanelSummary(document);
		}
	}

	$e.hooks.registerDataDependency(new PublishHook());

	elementor.on("document:loaded", onDocumentLoaded);

	if (elementor.documents && elementor.documents.getCurrent()) {
		onDocumentLoaded(getDocument());
	}
})(jQuery);

(function () {
	const config = window.PremiumHeaderFooterList;

	if (!config) {
		return;
	}

	const SEARCH_DELAY = 250;
	const CONFLICT = 409;
	const listStrings = config.strings.list;
	const { el, format } = window.PremiumHeaderFooterRules;
	let uid = 0;

	async function send(action, data) {
		const body = new URLSearchParams(
			Object.assign({ action, security: config.nonce }, data),
		);

		try {
			const response = await fetch(config.ajaxurl, {
				method: "POST",
				credentials: "same-origin",
				body,
			});
			const result = await response.json();

			return {
				ok: !!result.success,
				status: response.status,
				data: result.data || {},
			};
		} catch (e) {
			return { ok: false, status: 0, data: {} };
		}
	}

	function messageOf(result) {
		return (result.data && result.data.message) || listStrings.failed;
	}

	function openDialog(opener, isSmall, role) {
		const id = "pa-header-footer-dialog-" + ++uid;
		const dialog = el("dialog", {
			class: "pa-header-footer-dialog" + (isSmall ? " is-small" : ""),
			role,
			"aria-labelledby": id + "-title",
		});
		const title = el("h2", { id: id + "-title" });
		const body = el("div", {
			class: "pa-header-footer-dialog-body",
			id: id + "-body",
		});
		const footer = el("div", { class: "pa-header-footer-dialog-footer" });
		const cancel = el(
			"button",
			{ type: "button", class: "button" },
			listStrings.cancel,
		);

		dialog.append(title, body, footer);
		footer.append(cancel);
		document.body.append(dialog);

		// A dialog the user only reads or edits closes from its corner too. A confirmation asks for a
		// choice, so it keeps its buttons only. The button comes after the footer, so the focus a dialog gets
		// when it opens stays where it was before.
		if ("dialog" === role) {
			const close = el(
				"button",
				{
					type: "button",
					class: "pa-header-footer-dialog-close",
					"aria-label": listStrings.close,
				},
				"\u00d7",
			);

			close.addEventListener("click", function () {
				dialog.close();
			});
			dialog.append(close);
		}

		cancel.addEventListener("click", function () {
			dialog.close();
		});

		dialog.addEventListener("close", function () {
			dialog.remove();
			opener.focus();
		});

		dialog.showModal();

		return { dialog, title, body, footer };
	}

	function setBusy(button, busy) {
		button.disabled = busy;

		if (busy) {
			button.setAttribute("aria-busy", "true");
		} else {
			button.removeAttribute("aria-busy");
		}
	}

	function reloadWith(message) {
		wp.a11y.speak(message);
		window.location.reload();
	}

	// Switch to draft and Trash on a live item name what shows instead before they run.
	async function confirmAction(opener, isTrash) {
		const item = opener.dataset.item;
		const parts = openDialog(opener, true, "alertdialog");
		const message = el("p", { "aria-live": "polite", "aria-busy": "true" });
		const error = el("p", { class: "pa-header-footer-error", role: "alert" });
		const confirm = el(
			"button",
			{ type: "button", class: "button button-primary" },
			isTrash ? listStrings.trash : listStrings.toDraft,
		);

		parts.dialog.setAttribute("aria-describedby", parts.body.id);
		parts.title.textContent = format(
			isTrash ? listStrings.trashTitle : listStrings.toDraftTitle,
			opener.dataset.title,
		);
		parts.body.append(message, error);
		parts.footer.append(confirm);
		confirm.disabled = true;

		confirm.addEventListener("click", async function () {
			setBusy(confirm, true);
			error.textContent = "";

			const result = await send(
				isTrash ? config.actions.trash : config.actions.toDraft,
				{ item },
			);

			if (result.ok) {
				window.location.reload();
				return;
			}

			error.textContent = messageOf(result);
			setBusy(confirm, false);
		});

		const replacement = await send(config.actions.replacement, { item });

		message.removeAttribute("aria-busy");

		if (!replacement.ok) {
			error.textContent = messageOf(replacement);
			return;
		}

		message.textContent = replacement.data.message;
		confirm.disabled = false;
		confirm.focus();
	}

	function showFailure(opener, result) {
		const parts = openDialog(opener, true, "alertdialog");
		const error = el("p", { class: "pa-header-footer-error", role: "alert" });

		parts.dialog.setAttribute("aria-describedby", parts.body.id);
		parts.title.textContent = opener.textContent;
		parts.body.append(error);
		error.textContent = messageOf(result);
		parts.footer.firstChild.textContent = listStrings.close;
	}

	async function duplicate(opener) {
		if (opener.disabled) {
			return;
		}

		setBusy(opener, true);

		const result = await send(config.actions.duplicate, {
			item: opener.dataset.item,
		});

		if (result.ok) {
			reloadWith(listStrings.copyCreated);
			return;
		}

		setBusy(opener, false);
		showFailure(opener, result);
	}

	// The server answers with the editor of the version in that language, whether it made it now or it existed.
	async function translate(opener) {
		if (opener.disabled) {
			return;
		}

		setBusy(opener, true);

		const result = await send(config.actions.translate, {
			item: opener.dataset.item,
			language: opener.dataset.language,
		});

		if (result.ok && result.data.edit_url) {
			window.location.href = result.data.edit_url;
			return;
		}

		setBusy(opener, false);
		showFailure(opener, result);
	}

	// The same rows as the editor's "Where it shows", saved after the blocking checks.
	function openRules(opener) {
		const strings = config.strings[opener.dataset.part];
		const isLive = "1" === opener.dataset.live;
		const titles = JSON.parse(opener.dataset.titles);
		const parts = openDialog(opener, false, "dialog");
		const rowsBox = el("div", {
			role: "group",
			"aria-label": listStrings.rulesTitle,
		});
		const error = el("p", { class: "pa-header-footer-error", role: "alert" });
		const summary = el("p", {
			class: "pa-header-footer-summary",
			"aria-live": "polite",
		});
		const before = el("section", { class: "pa-header-footer-before" });
		const save = el(
			"button",
			{ type: "button", class: "button button-primary" },
			listStrings.save,
		);
		const rows = JSON.parse(opener.dataset.rows);
		let overlaps = [];
		let replaceIds = [];

		const rules = window.PremiumHeaderFooterRules.create(
			config,
			strings,
			titleOf,
		);
		const rowsEditor = rules.createRowsEditor({
			id: parts.body.id,
			rows,
			box: rowsBox,
			classes: {
				row: "pa-header-footer-rule",
				field: "",
				remove: "button",
				add: "button",
			},
			renderPicker: renderChosen,
			onChange: onRowsChange,
			focusOnRemove() {
				(rowsBox.querySelector("select") || rowsEditor.addButton).focus();
			},
		});

		function titleOf(place, id) {
			return (titles[place] || {})[id] || "#" + id;
		}

		function onRowsChange() {
			overlaps = [];
			replaceIds = [];
			error.textContent = "";
			summary.textContent = rules.summarize(rows);
			renderBefore();
		}

		function renderChosen(row, rowId) {
			const wrapper = el("div", { class: "pa-header-footer-rule-chosen" });
			const search = el("input", {
				type: "search",
				id: rowId + "-search",
				autocomplete: "off",
			});
			const chosen = el("ul");
			const results = el("ul", { "aria-live": "polite" });
			let timer = null;

			function renderChosenItems() {
				chosen.textContent = "";

				row.ids.forEach(function (id) {
					const item = el("li");
					const remove = el(
						"button",
						{
							type: "button",
							class: "button button-small",
							"aria-label": format(
								listStrings.removeChosen,
								titleOf(row.place, id),
							),
						},
						titleOf(row.place, id) + " ×",
					);

					remove.addEventListener("click", function () {
						row.ids = row.ids.filter(function (chosenId) {
							return chosenId !== id;
						});
						renderChosenItems();
						onRowsChange();
						search.focus();
					});

					item.append(remove);
					chosen.append(item);
				});
			}

			async function runSearch() {
				const place = rules.splitPlace(row.place);
				const result = await send(config.actions.search, {
					type: place.type,
					subtype: place.subtype,
					search: search.value,
					page: "1",
				});

				results.textContent = "";

				if (!result.ok) {
					results.append(
						el(
							"li",
							{ class: "pa-header-footer-error" },
							result.data.message || listStrings.searchFailed,
						),
					);
					return;
				}

				result.data.items.forEach(function (found) {
					const id = String(found.id);

					if (row.ids.indexOf(id) > -1) {
						return;
					}

					const item = el("li");
					const add = el(
						"button",
						{ type: "button", class: "button-link" },
						found.title,
					);

					add.addEventListener("click", function () {
						titles[row.place] = titles[row.place] || {};
						titles[row.place][id] = found.title;
						row.ids.push(id);
						results.textContent = "";
						search.value = "";
						renderChosenItems();
						onRowsChange();
						search.focus();
					});

					item.append(add);
					results.append(item);
				});

				if (!results.children.length) {
					results.append(el("li", {}, listStrings.noResults));
				}
			}

			search.addEventListener("input", function () {
				window.clearTimeout(timer);
				timer = window.setTimeout(runSearch, SEARCH_DELAY);
			});

			renderChosenItems();
			wrapper.append(
				el("label", { for: search.id }, strings.chosenItems),
				search,
				chosen,
				results,
			);

			return wrapper;
		}

		function renderOverlap(overlap) {
			const note = el("div", { class: "notice inline notice-error" });

			note.append(el("p", {}, rules.describeOverlap(overlap)));

			if (replaceIds.indexOf(overlap.id) > -1) {
				note.append(el("p", {}, format(strings.willReplace, overlap.title)));
				return note;
			}

			const replace = el(
				"button",
				{ type: "button", class: "button" },
				strings.replace,
			);

			replace.addEventListener("click", function () {
				replaceIds.push(overlap.id);
				error.textContent = "";
				renderBefore();
				wp.a11y.speak(format(strings.willReplace, overlap.title));
				save.focus();
			});

			note.append(
				el("p", {}, format(strings.overlapDetail, overlap.title)),
				el("p"),
			);
			note.lastChild.append(replace);

			return note;
		}

		function renderBefore() {
			before.textContent = "";
			before.hidden = !overlaps.length;

			if (!overlaps.length) {
				return;
			}

			before.append(el("h3", {}, strings.beforePublish));
			overlaps.forEach(function (overlap) {
				before.append(renderOverlap(overlap));
			});
		}

		async function saveRules() {
			if (isLive && !rules.hasShowRow(rows)) {
				error.textContent = strings.noPlace;
				rowsEditor.addButton.focus();
				return;
			}

			setBusy(save, true);
			error.textContent = "";

			const result = await send(config.actions.saveRules, {
				item: opener.dataset.item,
				rows: JSON.stringify(rows),
				replace: replaceIds.join(","),
			});

			if (result.ok) {
				reloadWith(listStrings.rulesSaved);
				return;
			}

			setBusy(save, false);

			if (
				CONFLICT === result.status &&
				result.data.overlaps &&
				result.data.overlaps.length
			) {
				overlaps = result.data.overlaps;
				error.textContent = strings.overlapLeft;
				renderBefore();
				before.querySelector("button").focus();
				return;
			}

			error.textContent = messageOf(result);
		}

		save.addEventListener("click", saveRules);

		parts.title.textContent = listStrings.rulesTitle;
		parts.body.append(rowsBox, rowsEditor.addButton, error, summary, before);
		parts.footer.append(save);
		rowsEditor.render();
		onRowsChange();
	}

	// The name only. The form lets Enter save.
	function rename(opener) {
		const parts = openDialog(opener, true, "dialog");
		const id = parts.title.id + "-name";
		const form = el("form", { id: id + "-form", novalidate: "" });
		const label = el("label", { for: id }, listStrings.name);
		const input = el("input", {
			type: "text",
			id,
			class: "widefat",
			required: "",
			value: opener.dataset.title,
		});
		const error = el("p", { class: "pa-header-footer-error", role: "alert" });
		const save = el(
			"button",
			{ type: "submit", class: "button button-primary", form: form.id },
			listStrings.save,
		);

		parts.title.textContent = listStrings.renameTitle;
		form.append(label, input, error);
		parts.body.append(form);
		parts.footer.append(save);
		input.select();

		form.addEventListener("submit", async function (event) {
			event.preventDefault();

			if (save.disabled) {
				return;
			}

			setBusy(save, true);
			error.textContent = "";

			const result = await send(config.actions.rename, {
				item: opener.dataset.item,
				title: input.value,
			});

			if (result.ok) {
				reloadWith(listStrings.renamed);
				return;
			}

			error.textContent = messageOf(result);
			setBusy(save, false);
			input.focus();
		});
	}

	// WordPress links an author to the list filtered by author, without the tab; this keeps the reader in it.
	const tab = new URLSearchParams(window.location.search).get(config.tabArg);

	if (tab) {
		document
			.querySelectorAll(".wp-list-table .column-author a")
			.forEach(function (link) {
				const url = new URL(link.href);

				url.searchParams.set(config.tabArg, tab);
				link.href = url.toString();
			});
	}

	document.addEventListener("click", function (event) {
		const opener = event.target.closest(".pa-header-footer-row-action");

		if (!opener) {
			return;
		}

		switch (opener.dataset.action) {
			case "rules":
				openRules(opener);
				break;
			case "rename":
				rename(opener);
				break;
			case "to-draft":
				confirmAction(opener, false);
				break;
			case "trash":
				confirmAction(opener, true);
				break;
			case "duplicate":
				duplicate(opener);
				break;
			case "translate":
				translate(opener);
				break;
		}
	});
})();

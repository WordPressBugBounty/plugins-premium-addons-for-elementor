// The Theme Builder list and the editor's publish dialog edit and describe rules the same way.
window.PremiumHeaderFooterRules = (function () {
	function format(text) {
		var values = Array.prototype.slice.call(arguments, 1),
			next = 0;

		return text.replace(/%(?:(\d+)\$)?[sd]/g, function (match, position) {
			return String(values[position ? position - 1 : next++]);
		});
	}

	function el(tag, attributes, text) {
		var node = document.createElement(tag);

		Object.keys(attributes || {}).forEach(function (name) {
			node.setAttribute(name, attributes[name]);
		});

		if (text) {
			node.textContent = text;
		}

		return node;
	}

	function select(id, options, value) {
		var node = el("select", { id: id });

		Object.keys(options).forEach(function (option) {
			node.append(el("option", { value: option }, options[option]));
		});
		node.value = value;

		return node;
	}

	/**
	 * @param {Object}   config  Place settings shared by both screens' configs.
	 * @param {Object}   strings Header or footer strings from Publish_Dialog::get_strings().
	 * @param {Function} titleOf Name of a chosen item, by place and ID.
	 */
	function create(config, strings, titleOf) {
		function splitPlace(place) {
			var parts = place.split(config.separator);

			return { type: parts[0], subtype: parts[1] || "" };
		}

		function isSearchable(place) {
			return config.searchablePlaces.indexOf(place) > -1;
		}

		// A row that names nothing yet, such as "Posts in" with no term, adds no place.
		function namesPlace(row) {
			return (
				splitPlace(row.place).type !== config.needsChoice || row.ids.length > 0
			);
		}

		function joinList(items) {
			if (items.length < 2) {
				return items.join("");
			}

			return (
				items.slice(0, -1).join(strings.listSeparator) +
				strings.listLast +
				items[items.length - 1]
			);
		}

		function rowLabel(row) {
			if (isSearchable(row.place) && row.ids.length) {
				return joinList(
					row.ids.map(function (id) {
						return titleOf(row.place, id);
					}),
				);
			}

			return config.places[row.place] || row.place;
		}

		function labelsOf(rows, list) {
			return rows
				.filter(function (row) {
					return row.list === list && namesPlace(row);
				})
				.map(rowLabel);
		}

		function hasShowRow(rows) {
			return labelsOf(rows, config.lists[0]).length > 0;
		}

		// Where it shows, and what shows on the excepted pages.
		function summarize(rows) {
			var shown = labelsOf(rows, config.lists[0]),
				excepted = labelsOf(rows, config.lists[1]),
				sentence;

			if (!shown.length) {
				return strings.notShown;
			}

			sentence =
				format(strings.showsOn, joinList(shown)) +
				(excepted.length ? format(strings.except, joinList(excepted)) : "") +
				".";

			if (excepted.length) {
				sentence +=
					" " +
					format(strings.exceptFallback, joinList(excepted), strings.part);
			}

			return sentence;
		}

		function describeOverlap(overlap) {
			return format(
				strings.overlap,
				overlap.title,
				joinList(overlap.places.map(rowLabel)),
				format(
					1 === overlap.pages ? strings.onePage : strings.manyPages,
					overlap.pages,
				),
			);
		}

		/**
		 * @param {Object} options id, rows (changed in place), box, classes, renderPicker (the search of chosen
		 *                         items), onChange, focusOnRemove, and optional pickerLast and beforeClear.
		 */
		function createRowsEditor(options) {
			var rows = options.rows,
				box = options.box,
				classes = options.classes,
				addButton = el(
					"button",
					{ type: "button", class: classes.add },
					strings.addRule,
				);

			function field(labelText, control) {
				var wrapper = el("div", { class: classes.field });

				wrapper.append(el("label", { for: control.id }, labelText), control);

				return wrapper;
			}

			function renderRow(row, index) {
				var number = index + 1,
					rowId = options.id + "-row-" + number,
					wrapper = el("div", { class: classes.row }),
					lists = {},
					list,
					place,
					remove;

				lists[config.lists[0]] = strings.showOn;
				lists[config.lists[1]] = strings.exceptOn;

				list = select(rowId + "-list", lists, row.list);
				place = select(rowId + "-place", config.places, row.place);
				remove = el(
					"button",
					{
						type: "button",
						class: classes.remove,
						"aria-label": format(strings.removeRule, number),
					},
					strings.remove,
				);

				list.addEventListener("change", function () {
					row.list = list.value;
					options.onChange();
				});

				place.addEventListener("change", function () {
					row.place = place.value;
					row.ids = [];
					render();
					options.onChange();
					document.getElementById(place.id).focus();
				});

				remove.addEventListener("click", function () {
					rows.splice(index, 1);
					render();
					options.onChange();
					options.focusOnRemove();
				});

				wrapper.append(
					field(format(strings.rule, number), list),
					field(strings.place, place),
					remove,
				);

				if (isSearchable(row.place)) {
					wrapper.insertBefore(
						options.renderPicker(row, rowId),
						options.pickerLast ? null : remove,
					);
				}

				return wrapper;
			}

			function render() {
				if (options.beforeClear) {
					options.beforeClear();
				}

				box.textContent = "";
				rows.forEach(function (row, index) {
					box.append(renderRow(row, index));
				});
			}

			addButton.addEventListener("click", function () {
				rows.push({ list: config.lists[0], place: config.entireSite, ids: [] });
				render();
				options.onChange();
				box.lastChild.querySelector("select").focus();
			});

			return { render: render, addButton: addButton };
		}

		return {
			createRowsEditor: createRowsEditor,
			splitPlace: splitPlace,
			hasShowRow: hasShowRow,
			summarize: summarize,
			describeOverlap: describeOverlap,
		};
	}

	return { el: el, format: format, create: create };
})();

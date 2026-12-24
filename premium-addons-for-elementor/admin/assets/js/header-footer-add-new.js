(function () {
	const opener = document.querySelector(".pa-header-footer-add-new");
	const dialog =
		opener && document.getElementById(opener.getAttribute("aria-controls"));

	if (!dialog) {
		return;
	}

	const CONTAINER_OFF = "pa_header_footer_container_off";
	const form = dialog.querySelector("form");
	const create = form.querySelector('[type="submit"]');
	const error = form.querySelector(".pa-header-footer-add-new-error");
	const containerOff = form.querySelector(".pa-header-footer-container-off");
	const turnOn = containerOff.querySelector(
		".pa-header-footer-turn-on-container",
	);

	function showError(data) {
		error.textContent = (data && data.message) || form.dataset.error;
		containerOff.hidden = !data || CONTAINER_OFF !== data.code;
	}

	function clearError() {
		error.textContent = "";
		containerOff.hidden = true;
	}

	// The buttons stay busy until the editor opens, so a second click never sends a second request.
	function setBusy(control, busy) {
		create.disabled = busy;
		turnOn.disabled = busy;

		if (busy) {
			control.setAttribute("aria-busy", "true");
		} else {
			control.removeAttribute("aria-busy");
		}
	}

	async function post(body) {
		try {
			const response = await fetch(form.getAttribute("action"), {
				method: "POST",
				credentials: "same-origin",
				body,
			});

			return await response.json();
		} catch (e) {
			return null;
		}
	}

	async function createItem(control) {
		setBusy(control, true);
		clearError();

		const result = await post(new FormData(form));

		if (result && result.success) {
			window.location.assign(result.data.edit_url);
			return;
		}

		showError(result && result.data);
		setBusy(control, false);
		(containerOff.hidden ? create : turnOn).focus();
	}

	opener.addEventListener("click", function () {
		clearError();

		if (containerOff.dataset.message) {
			showError({
				code: CONTAINER_OFF,
				message: containerOff.dataset.message,
			});
		}

		dialog.showModal();
	});

	form
		.querySelectorAll(".pa-header-footer-add-new-cancel")
		.forEach(function (cancel) {
			cancel.addEventListener("click", function () {
				dialog.close();
			});
		});

	dialog.addEventListener("close", function () {
		opener.focus();
	});

	form.addEventListener("submit", function (event) {
		event.preventDefault();

		if (!create.disabled) {
			createItem(create);
		}
	});

	turnOn.addEventListener("click", async function () {
		if (!form.reportValidity()) {
			return;
		}

		setBusy(turnOn, true);

		const body = new FormData();
		body.append("action", containerOff.dataset.action);
		body.append("security", form.elements.security.value);

		const result = await post(body);

		if (!result || !result.success) {
			showError(result && result.data);
			setBusy(turnOn, false);
			(containerOff.hidden ? create : turnOn).focus();
			return;
		}

		containerOff.dataset.message = "";
		createItem(turnOn);
	});
})();

(function () {
	"use strict";

	var SCROLLED_CLASS = "pa-hf-header--scrolled",
		HEIGHT_PROPERTY = "--pa-hf-header-height",
		FULL_HEIGHT_PROPERTY = "--pa-hf-header-full-height",
		SCROLL_THRESHOLD = 20,
		LOGO_SELECTOR =
			".pa-hf-logo img, .elementor-widget-premium-site-logo img, .elementor-widget-theme-site-logo img",
		LOGO_CLASS = "pa-hf-logo-image",
		LOGO_WIDTH_PROPERTY = "--pa-hf-logo-width",
		LOGO_HEIGHT_PROPERTY = "--pa-hf-logo-height",
		header = document.querySelector(".pa-hf-header--sticky");

	if (!header) {
		return;
	}

	// A transparent sticky header has no height of its own, so its content is what gets measured.
	var content = header.querySelector(".elementor") || header,
		logos = header.classList.contains("pa-hf-header--shrinking")
			? header.querySelectorAll(LOGO_SELECTOR)
			: [],
		isSticking = false;

	// A logo shrinks from the size it was given, because a size of auto does not animate. It is measured at
	// its own size, with the widget's sizing rules, so a new screen width gives it a new starting size. Only at
	// the top and not from the resize observer, which also fires while the logo grows back.
	function measureLogos() {
		if (header.classList.contains(SCROLLED_CLASS)) {
			return;
		}

		Array.prototype.forEach.call(logos, function (logo) {
			logo.classList.remove(LOGO_CLASS);

			if (logo.offsetHeight) {
				logo.style.setProperty(LOGO_WIDTH_PROPERTY, logo.offsetWidth + "px");
				logo.style.setProperty(LOGO_HEIGHT_PROPERTY, logo.offsetHeight + "px");
				logo.classList.add(LOGO_CLASS);
			}
		});
	}

	// The full height lets a shrinking header keep its room in the page, so the content below does not jump.
	function updateHeight() {
		var isFullSize = !header.classList.contains(SCROLLED_CLASS),
			height = content.offsetHeight + "px";

		document.documentElement.style.setProperty(HEIGHT_PROPERTY, height);

		if (isFullSize) {
			header.style.setProperty(FULL_HEIGHT_PROPERTY, height);
		}
	}

	// The scrolled state only ends at the very top, so a small scroll back does not make the header flicker.
	function updateScrolled() {
		if (!isSticking || window.scrollY <= 0) {
			header.classList.remove(SCROLLED_CLASS);
		} else if (window.scrollY > SCROLL_THRESHOLD) {
			header.classList.add(SCROLLED_CLASS);
		}
	}

	// The stylesheet decides on which devices the header sticks.
	function updateDevice() {
		isSticking = "sticky" === window.getComputedStyle(header).position;
		updateScrolled();
	}

	if ("ResizeObserver" in window) {
		new ResizeObserver(updateHeight).observe(content);
	}

	Array.prototype.forEach.call(logos, function (logo) {
		logo.addEventListener("load", measureLogos);
	});

	window.addEventListener("resize", function () {
		measureLogos();
		updateHeight();
		updateDevice();
	});
	window.addEventListener("scroll", updateScrolled, { passive: true });

	measureLogos();
	updateHeight();
	updateDevice();
})();

(() => {
  "use strict";

  const FIELD_SELECTOR = 'input[type="date"]:not([data-native-calendar]), input[type="datetime-local"]:not([data-native-calendar])';
  const nativeValue = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, "value");
  let active = null;
  let generatedId = 0;

  const readValue = (input) => nativeValue.get.call(input);
  const writeValue = (input, value) => nativeValue.set.call(input, value);
  const pad = (value) => String(value).padStart(2, "0");
  const localDateString = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
  const parseIsoDate = (value) => {
    const match = String(value || "").match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return null;
    const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
    return date.getFullYear() === Number(match[1]) && date.getMonth() === Number(match[2]) - 1 && date.getDate() === Number(match[3]) ? date : null;
  };
  const monthStart = (date) => new Date(date.getFullYear(), date.getMonth(), 1);
  const isoFromParts = (year, month, day) => {
    const date = new Date(year, month - 1, day);
    return date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day ? localDateString(date) : null;
  };

  function parseDisplay(value, type, displayFormat = "") {
    const raw = String(value || "").trim();
    if (!raw) return "";
    if (displayFormat === "month-name") {
      const named = raw.match(/^([A-Za-z]{3})\s+(\d{1,2}),\s*(\d{4})$/);
      if (named) {
        const month = ["jan", "feb", "mar", "apr", "may", "jun", "jul", "aug", "sep", "oct", "nov", "dec"].indexOf(named[1].toLowerCase());
        const day = month >= 0 ? isoFromParts(Number(named[3]), month + 1, Number(named[2])) : null;
        return type === "date" ? day : null;
      }
    }
    const iso = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?$/);
    if (iso) {
      const day = isoFromParts(Number(iso[1]), Number(iso[2]), Number(iso[3]));
      if (!day) return null;
      if (type === "date") return day;
      const hour = Number(iso[4] || 0);
      const minute = Number(iso[5] || 0);
      return hour < 24 && minute < 60 ? `${day}T${pad(hour)}:${pad(minute)}` : null;
    }
    const display = raw.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2})\s*(AM|PM)?)?$/i);
    if (!display) return null;
    const day = isoFromParts(Number(display[3]), Number(display[1]), Number(display[2]));
    if (!day) return null;
    if (type === "date") return display[4] ? null : day;
    let hour = Number(display[4] || 0);
    const minute = Number(display[5] || 0);
    if (display[6]) {
      if (hour < 1 || hour > 12) return null;
      hour = (hour % 12) + (display[6].toUpperCase() === "PM" ? 12 : 0);
    }
    return hour < 24 && minute < 60 ? `${day}T${pad(hour)}:${pad(minute)}` : null;
  }

  function formatDisplay(value, type, displayFormat = "") {
    const raw = String(value || "");
    if (!raw) return "";
    const date = parseIsoDate(raw);
    if (!date) return raw;
    const dateLabel = displayFormat === "month-name"
      ? new Intl.DateTimeFormat("en-US", { month: "short", day: "numeric", year: "numeric" }).format(date)
      : `${pad(date.getMonth() + 1)}/${pad(date.getDate())}/${date.getFullYear()}`;
    if (type !== "datetime-local") return dateLabel;
    const time = raw.match(/[T ](\d{2}):(\d{2})/);
    return `${dateLabel}${time ? ` ${time[1]}:${time[2]}` : ""}`;
  }

  function isWithinBounds(storage, value) {
    const date = String(value || "").slice(0, 10);
    const min = String(storage.getAttribute("min") || "").slice(0, 10);
    const max = String(storage.getAttribute("max") || "").slice(0, 10);
    return (!min || date >= min) && (!max || date <= max);
  }

  function syncDisplay(storage) {
    const display = storage._sharedCalendarDisplay;
    if (display) display.value = formatDisplay(readValue(storage), storage.dataset.sharedCalendarType, storage.dataset.sharedCalendarDisplayFormat);
  }

  function setStorageValue(storage, value, notify = false) {
    writeValue(storage, value);
    syncDisplay(storage);
    const display = storage._sharedCalendarDisplay;
    if (display) display.setCustomValidity("");
    if (notify) {
      storage.dispatchEvent(new Event("input", { bubbles: true }));
      storage.dispatchEvent(new Event("change", { bubbles: true }));
    }
  }

  function updateFromDisplay(storage, { notify = false, canonicalize = false } = {}) {
    const display = storage._sharedCalendarDisplay;
    if (!display) return true;
    const value = parseDisplay(display.value, storage.dataset.sharedCalendarType, storage.dataset.sharedCalendarDisplayFormat);
    if (value === null || (value && !isWithinBounds(storage, value))) {
      display.setCustomValidity(value === null ? (storage.dataset.sharedCalendarDisplayFormat === "month-name" ? "Enter a valid date such as Jan 1, 2025." : "Enter a valid date in MM/DD/YYYY format.") : "Date must be within the allowed range.");
      return false;
    }
    if (!value && display.required) {
      display.setCustomValidity("Choose a date.");
      return false;
    }
    display.setCustomValidity("");
    writeValue(storage, value);
    if (canonicalize) syncDisplay(storage);
    if (notify) {
      storage.dispatchEvent(new Event("input", { bubbles: true }));
      storage.dispatchEvent(new Event("change", { bubbles: true }));
    }
    return true;
  }

  function weekNumber(date) {
    const firstDay = new Date(date.getFullYear(), 0, 1);
    const dayOfYear = Math.floor((date - firstDay) / 86400000);
    return Math.ceil((dayOfYear + firstDay.getDay() + 1) / 7);
  }

  function monthLabel(date) {
    return new Intl.DateTimeFormat(undefined, { month: "short", year: "numeric" }).format(date);
  }

  function closePicker() {
    if (!active) return;
    window.removeEventListener("resize", positionPicker);
    window.removeEventListener("scroll", positionPicker, true);
    active.display.setAttribute("aria-expanded", "false");
    active.popover.remove();
    active = null;
  }

  function positionPicker() {
    if (!active || !active.display.isConnected) return closePicker();
    const rect = active.wrapper.getBoundingClientRect();
    const popover = active.popover;
    const width = popover.offsetWidth || 300;
    const height = popover.offsetHeight || 320;
    const left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8));
    const below = rect.bottom + 6;
    const top = below + height <= window.innerHeight - 8 ? below : Math.max(8, rect.top - height - 6);
    popover.style.left = `${left}px`;
    popover.style.top = `${top}px`;
  }

  function renderPicker() {
    if (!active) return;
    const { storage, display, type, month, popover } = active;
    const today = new Date();
    const selectedValue = readValue(storage).slice(0, 10);
    const first = monthStart(month);
    const gridStart = new Date(first.getFullYear(), first.getMonth(), 1 - first.getDay());
    const weekdays = Array.from({ length: 7 }, (_, index) => new Intl.DateTimeFormat(undefined, { weekday: "narrow" }).format(new Date(2026, 10, 1 + index)));
    const cells = Array.from({ length: 6 }, (_, row) => {
      const weekStart = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + row * 7);
      const days = Array.from({ length: 7 }, (_, column) => {
        const day = new Date(weekStart.getFullYear(), weekStart.getMonth(), weekStart.getDate() + column);
        const iso = localDateString(day);
        const outside = day.getMonth() !== month.getMonth();
        const unavailable = !isWithinBounds(storage, iso);
        const classes = ["shared-calendar-day", outside ? "is-outside" : "", iso === selectedValue ? "is-selected" : "", iso === localDateString(today) ? "is-today" : ""].filter(Boolean).join(" ");
        return `<button type="button" class="${classes}" data-calendar-day="${iso}" ${unavailable ? "disabled" : ""} aria-label="${new Intl.DateTimeFormat(undefined, { dateStyle: "full" }).format(day)}">${day.getDate()}</button>`;
      }).join("");
      return `<span class="shared-calendar-week-number">${weekNumber(weekStart)}</span>${days}`;
    }).join("");
    const timeValue = type === "datetime-local" ? (readValue(storage).match(/[T ](\d{2}:\d{2})/)?.[1] || "09:00") : "";
    const todayValue = localDateString(today);
    const todayDisabled = !isWithinBounds(storage, todayValue);
    popover.innerHTML = `<div class="shared-calendar-header"><button type="button" class="shared-calendar-nav" data-calendar-nav="previous" aria-label="Previous month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button><span class="shared-calendar-month" aria-live="polite">${monthLabel(month)}</span><button type="button" class="shared-calendar-nav" data-calendar-nav="next" aria-label="Next month"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button></div><div class="shared-calendar-grid"><span class="shared-calendar-week-heading" aria-hidden="true"></span>${weekdays.map((day) => `<span class="shared-calendar-weekday">${day}</span>`).join("")}${cells}</div>${type === "datetime-local" ? `<label class="shared-calendar-time">Time <input type="time" data-calendar-time value="${timeValue}"></label>` : ""}<div class="shared-calendar-footer"><button type="button" data-calendar-clear>Clear</button><button type="button" data-calendar-today="" ${todayDisabled ? "disabled" : ""}>Today</button></div>`;
    popover.dataset.storageType = type;
    positionPicker();
  }

  function openPicker(storage) {
    if (!storage?._sharedCalendarDisplay || storage.disabled || storage.readOnly) return;
    if (active?.storage === storage) { positionPicker(); return; }
    closePicker();
    const display = storage._sharedCalendarDisplay;
    updateFromDisplay(storage, { canonicalize: true });
    const selected = parseIsoDate(readValue(storage));
    const month = selected ? monthStart(selected) : monthStart(new Date());
    const popover = document.createElement("section");
    popover.className = "shared-calendar-popover";
    popover.setAttribute("role", "dialog");
    popover.setAttribute("aria-label", "Choose a date");
    document.body.append(popover);
    active = { storage, display, wrapper: display.closest(".shared-calendar-control"), popover, month, type: storage.dataset.sharedCalendarType };
    display.setAttribute("aria-expanded", "true");
    renderPicker();
    window.addEventListener("resize", positionPicker);
    window.addEventListener("scroll", positionPicker, true);
  }

  function decorate(input) {
    if (!(input instanceof HTMLInputElement) || input.hasAttribute("data-shared-calendar-storage")) return;
    const type = input.type;
    if (type !== "date" && type !== "datetime-local") return;
    const oldId = input.id;
    const wasRequired = input.required;
    const isDisabled = input.disabled;
    const isReadOnly = input.readOnly;
    const label = input.getAttribute("aria-label") || input.labels?.[0]?.textContent?.trim() || "Choose a date";
    const display = document.createElement("input");
    display.type = "text";
    display.className = `shared-calendar-display${input.className ? ` ${input.className}` : ""}`;
    display.value = formatDisplay(readValue(input), type, input.dataset.sharedCalendarDisplayFormat);
    display.placeholder = type === "date" ? "MM/DD/YYYY" : "MM/DD/YYYY HH:MM";
    display.autocomplete = "off";
    display.inputMode = "numeric";
    display.spellcheck = false;
    display.required = wasRequired;
    display.disabled = isDisabled;
    display.readOnly = isReadOnly;
    display.setAttribute("aria-label", label);
    display.setAttribute("aria-haspopup", "dialog");
    display.setAttribute("aria-expanded", "false");
    display.dataset.sharedCalendarVisible = "true";
    if (input.getAttribute("aria-describedby")) display.setAttribute("aria-describedby", input.getAttribute("aria-describedby"));
    display.id = oldId ? `${oldId}__calendar_display` : `shared-calendar-display-${++generatedId}`;

    const wrapper = document.createElement("span");
    wrapper.className = "shared-calendar-control";
    const button = document.createElement("button");
    button.type = "button";
    button.className = "shared-calendar-trigger";
    button.setAttribute("aria-label", "Open calendar");
    button.setAttribute("aria-haspopup", "dialog");
    button.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M7.5 3.5v3M16.5 3.5v3M3.5 9.5h17"/></svg>`;
    button.disabled = isDisabled || isReadOnly;

    input.dataset.sharedCalendarType = type;
    input.dataset.sharedCalendarStorage = "true";
    input.classList.add("shared-calendar-storage");
    input.type = "hidden";
    input.required = false;
    input.setAttribute("aria-hidden", "true");
    input.tabIndex = -1;
    input._sharedCalendarDisplay = display;
    input._sharedCalendarNativeValue = nativeValue;
    Object.defineProperty(input, "value", {
      configurable: true,
      get() { return nativeValue.get.call(this); },
      set(value) { nativeValue.set.call(this, value); syncDisplay(this); },
    });
    input.replaceWith(wrapper);
    wrapper.append(display, input, button);
    for (const associatedLabel of document.querySelectorAll("label[for]")) {
      if (associatedLabel.htmlFor === oldId && oldId) associatedLabel.htmlFor = display.id;
    }
    display.addEventListener("focus", () => openPicker(input));
    display.addEventListener("click", () => openPicker(input));
    display.addEventListener("input", () => updateFromDisplay(input));
    display.addEventListener("change", () => updateFromDisplay(input, { notify: true, canonicalize: true }));
    display.addEventListener("blur", () => updateFromDisplay(input, { canonicalize: true }));
    button.addEventListener("mousedown", (event) => event.preventDefault());
    button.addEventListener("click", () => { display.focus({ preventScroll: true }); openPicker(input); });
  }

  document.addEventListener("click", (event) => {
    if (!active) return;
    const dayButton = event.target.closest("[data-calendar-day]");
    if (dayButton && active.popover.contains(dayButton)) {
      const iso = dayButton.dataset.calendarDay;
      let value = iso;
      if (active.type === "datetime-local") {
        const time = active.popover.querySelector("[data-calendar-time]")?.value || "09:00";
        value = `${iso}T${time}`;
      }
      setStorageValue(active.storage, value, true);
      active.display.setAttribute("aria-expanded", "false");
      active.display.focus({ preventScroll: true });
      closePicker();
      return;
    }
    const nav = event.target.closest("[data-calendar-nav]");
    if (nav && active.popover.contains(nav)) {
      active.month = new Date(active.month.getFullYear(), active.month.getMonth() + (nav.dataset.calendarNav === "next" ? 1 : -1), 1);
      renderPicker();
      return;
    }
    if (event.target.closest("[data-calendar-clear]") && active.popover.contains(event.target.closest("[data-calendar-clear]"))) {
      setStorageValue(active.storage, "", true);
      active.display.setAttribute("aria-expanded", "false");
      active.display.focus({ preventScroll: true });
      closePicker();
      return;
    }
    if (event.target.closest("[data-calendar-today]") && active.popover.contains(event.target.closest("[data-calendar-today]"))) {
      const iso = localDateString(new Date());
      let value = iso;
      if (active.type === "datetime-local") value = `${iso}T${active.popover.querySelector("[data-calendar-time]")?.value || "09:00"}`;
      setStorageValue(active.storage, value, true);
      active.display.setAttribute("aria-expanded", "false");
      active.display.focus({ preventScroll: true });
      closePicker();
      return;
    }
    if (active && !active.popover.contains(event.target) && !active.wrapper.contains(event.target)) {
      active.display.setAttribute("aria-expanded", "false");
      closePicker();
    }
  });

  document.addEventListener("change", (event) => {
    if (!active || !event.target.matches("[data-calendar-time]")) return;
    const date = readValue(active.storage).slice(0, 10) || localDateString(active.month);
    const time = event.target.value || "09:00";
    setStorageValue(active.storage, `${date}T${time}`, true);
    renderPicker();
    active.display.focus({ preventScroll: true });
  });

  document.addEventListener("pointerdown", (event) => {
    if (active && !active.popover.contains(event.target) && !active.wrapper.contains(event.target)) {
      active.display.setAttribute("aria-expanded", "false");
      closePicker();
    }
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && active) {
      event.preventDefault();
      active.display.setAttribute("aria-expanded", "false");
      closePicker();
    }
  });

  document.addEventListener("submit", (event) => {
    const fields = [...event.target.querySelectorAll("input[data-shared-calendar-storage]")];
    for (const storage of fields) {
      if (!updateFromDisplay(storage, { canonicalize: true })) {
        event.preventDefault();
        event.stopImmediatePropagation();
        storage._sharedCalendarDisplay.reportValidity();
        return;
      }
    }
  }, true);

  document.addEventListener("reset", (event) => {
    window.setTimeout(() => event.target.querySelectorAll("input[data-shared-calendar-storage]").forEach(syncDisplay), 0);
  }, true);

  const observer = new MutationObserver((records) => {
    for (const record of records) {
      if (record.type === "attributes") {
        if (record.target.matches(FIELD_SELECTOR)) decorate(record.target);
        continue;
      }
      for (const node of record.addedNodes) {
        if (!(node instanceof Element)) continue;
        if (node.matches(FIELD_SELECTOR)) decorate(node);
        node.querySelectorAll(FIELD_SELECTOR).forEach(decorate);
      }
    }
    if (active && !active.display.isConnected) closePicker();
  });

  function initialize() {
    document.querySelectorAll(FIELD_SELECTOR).forEach(decorate);
    observer.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ["type"] });
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", initialize, { once: true });
  else initialize();
})();

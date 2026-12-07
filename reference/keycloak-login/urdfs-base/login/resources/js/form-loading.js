"use strict";

(() => {
  const defaultLabel = document.body.dataset.loadingText;
  if (!defaultLabel) {
    throw new Error("The URDFS theme is missing its loading label.");
  }

  const activeForms = new Map();
  const activeLinks = new Map();

  function showLoading(element) {
    const original = document.createDocumentFragment();
    while (element.firstChild) original.appendChild(element.firstChild);
    const content = document.createElement("span");
    content.className = "urdfs-loading-content";
    content.setAttribute("role", "status");
    content.setAttribute("aria-live", "polite");
    const spinner = document.createElement("span");
    spinner.className = "urdfs-loading-spinner";
    spinner.setAttribute("aria-hidden", "true");
    const label = document.createElement("span");
    label.textContent = element.dataset.loadingText || defaultLabel;
    content.append(spinner, label);
    element.appendChild(content);
    element.setAttribute("aria-busy", "true");
    element.classList.add("is-loading");
    return () => {
      content.remove();
      element.appendChild(original);
      element.removeAttribute("aria-busy");
      element.classList.remove("is-loading");
    };
  }

  document.addEventListener("submit", (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
    if (activeForms.has(form)) {
      event.preventDefault();
      return;
    }

    const submitter = event.submitter;
    const button = submitter instanceof HTMLButtonElement
      ? submitter
      : submitter == null
        ? Array.from(form.elements).find((element) =>
            element instanceof HTMLButtonElement && element.type === "submit" && !element.disabled)
        : null;
    if (!button) return;

    const controls = Array.from(form.elements).filter((element) =>
      (element instanceof HTMLButtonElement || element instanceof HTMLInputElement) &&
      (element.type === "submit" || element.type === "image"));
    const disabled = controls.map((element) => element.disabled);
    let submittedValue;
    if (submitter === button && button.name) {
      submittedValue = document.createElement("input");
      submittedValue.type = "hidden";
      submittedValue.name = button.name;
      submittedValue.value = button.value;
      form.appendChild(submittedValue);
    }
    const restoreContent = showLoading(button);
    controls.forEach((element) => { element.disabled = true; });
    activeForms.set(form, () => {
      restoreContent();
      controls.forEach((element, index) => { element.disabled = disabled[index]; });
      submittedValue?.remove();
    });
  });

  document.addEventListener("click", (event) => {
    const link = event.target instanceof Element
      ? event.target.closest("a[data-urdfs-navigation]")
      : null;
    if (!link || event.defaultPrevented || event.button !== 0 ||
        event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
        link.hasAttribute("download") || (link.target && link.target !== "_self")) return;
    if (activeLinks.has(link)) {
      event.preventDefault();
      return;
    }
    activeLinks.set(link, showLoading(link));
  });

  window.addEventListener("pageshow", (event) => {
    if (!event.persisted) return;
    activeForms.forEach((restore) => restore());
    activeLinks.forEach((restore) => restore());
    activeForms.clear();
    activeLinks.clear();
  });
})();

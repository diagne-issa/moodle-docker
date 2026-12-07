"use strict";

// Bouton afficher / masquer des champs mot de passe des pages secondaires.
document.querySelectorAll("[data-urdfs-toggle]").forEach((toggle) => {
  const input = document.getElementById(toggle.dataset.urdfsToggle);
  const showIcon = toggle.querySelector(".password-toggle-show");
  const hideIcon = toggle.querySelector(".password-toggle-hide");
  if (!(input instanceof HTMLInputElement)) {
    return;
  }
  toggle.addEventListener("click", () => {
    const show = input.type === "password";
    input.type = show ? "text" : "password";
    toggle.setAttribute("aria-label", show ? toggle.dataset.hideLabel : toggle.dataset.showLabel);
    toggle.setAttribute("aria-pressed", String(show));
    showIcon?.toggleAttribute("hidden", !show);
    hideIcon?.toggleAttribute("hidden", show);
  });
});

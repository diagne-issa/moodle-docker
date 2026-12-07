"use strict";

const registerForm = document.getElementById("kc-register-form");
if (!(registerForm instanceof HTMLFormElement)) {
  throw new Error("The URDFS registration form is missing its required controls.");
}

for (const toggle of registerForm.querySelectorAll("[data-password-toggle]")) {
  if (!(toggle instanceof HTMLButtonElement)) {
    throw new Error("The URDFS registration form has an invalid password toggle.");
  }

  const input = document.getElementById(toggle.dataset.passwordToggle);
  const showLabel = toggle.dataset.showLabel;
  const hideLabel = toggle.dataset.hideLabel;

  if (!(input instanceof HTMLInputElement) || !showLabel || !hideLabel) {
    throw new Error("The URDFS registration form is missing password toggle controls.");
  }

  toggle.addEventListener("click", () => {
    const showPassword = input.type === "password";
    input.type = showPassword ? "text" : "password";
    toggle.setAttribute("aria-label", showPassword ? hideLabel : showLabel);
    toggle.setAttribute("aria-pressed", String(showPassword));
  });
}

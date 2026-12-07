"use strict";

const passwordInput = document.getElementById("password");
const passwordToggle = document.getElementById("kc-password-toggle");
const passwordShowIcon = document.getElementById("kc-password-show-icon");
const passwordHideIcon = document.getElementById("kc-password-hide-icon");

if (
  !(passwordInput instanceof HTMLInputElement) ||
  !(passwordToggle instanceof HTMLButtonElement) ||
  !(passwordShowIcon instanceof SVGElement) ||
  !(passwordHideIcon instanceof SVGElement)
) {
  throw new Error("The URDFS login form is missing its required controls.");
}

const showPasswordLabel = passwordToggle.dataset.showLabel;
const hidePasswordLabel = passwordToggle.dataset.hideLabel;

if (!showPasswordLabel || !hidePasswordLabel) {
  throw new Error("The URDFS login form is missing password toggle labels.");
}

passwordToggle.addEventListener("click", () => {
  const showPassword = passwordInput.type === "password";

  passwordInput.type = showPassword ? "text" : "password";
  passwordToggle.setAttribute("aria-label", showPassword ? hidePasswordLabel : showPasswordLabel);
  passwordToggle.setAttribute("aria-pressed", String(showPassword));
  passwordShowIcon.toggleAttribute("hidden", !showPassword);
  passwordHideIcon.toggleAttribute("hidden", showPassword);
});

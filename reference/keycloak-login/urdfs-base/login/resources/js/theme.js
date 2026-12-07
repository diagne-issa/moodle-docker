"use strict";

(() => {
  const key = "urdfs-hub.theme";
  const cookieName = "urdfs_theme";
  const host = location.hostname.toLowerCase();
  const domain = ["urdfs.dev", "urdfs.sn"].find((value) => host === value || host.endsWith(`.${value}`));
  const readShared = () => {
    if (!domain) return undefined;
    try {
      const value = document.cookie.split("; ").find((part) => part.startsWith(`${cookieName}=`))?.slice(cookieName.length + 1);
      return value === "dark" || value === "light" ? value : undefined;
    } catch (error) {
      console.warn("Unable to read the shared theme preference.", error);
    }
  };
  let stored;
  try {
    stored = localStorage.getItem(key);
  } catch (error) {
    console.warn("Unable to read the theme preference.", error);
  }
  const shared = readShared();
  const theme = shared || (stored === "dark" || stored === "light"
    ? stored
    : window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light");
  document.documentElement.dataset.theme = theme;

  document.addEventListener("DOMContentLoaded", () => {
    const button = document.getElementById("theme-toggle");
    if (!(button instanceof HTMLButtonElement)) {
      throw new Error("The URDFS theme toggle is missing.");
    }
    const updateLabel = () => {
      const label = document.documentElement.dataset.theme === "dark"
        ? button.dataset.lightLabel
        : button.dataset.darkLabel;
      if (!label) throw new Error("The URDFS theme toggle is missing its label.");
      button.setAttribute("aria-label", label);
      button.title = label;
    };
    updateLabel();
    const sync = () => {
      const current = readShared();
      if (current) {
        document.documentElement.dataset.theme = current;
        updateLabel();
      }
    };
    window.addEventListener("focus", sync);
    window.addEventListener("pageshow", sync);
    document.addEventListener("visibilitychange", sync);
    button.addEventListener("click", () => {
      const next = document.documentElement.dataset.theme === "dark" ? "light" : "dark";
      document.documentElement.dataset.theme = next;
      updateLabel();
      if (domain && location.protocol === "https:") {
        try {
          document.cookie = `${cookieName}=${next}; Domain=${domain}; Path=/; Max-Age=31536000; SameSite=Lax; Secure`;
          if (readShared() !== next) console.warn("Unable to save the shared theme preference.");
        } catch (error) {
          console.warn("Unable to save the shared theme preference.", error);
        }
      }
      try {
        localStorage.setItem(key, next);
      } catch (error) {
        console.warn("Unable to save the theme preference.", error);
      }
    });
    const languageButton = document.querySelector(".login-locale-toggle");
    if (languageButton) {
      languageButton.addEventListener("click", () => {
        const language = languageButton.dataset.languageTarget;
        if ((language === "en" || language === "fr") && domain && location.protocol === "https:") {
          document.cookie = `urdfs_language=${language}; Domain=${domain}; Path=/; Max-Age=31536000; SameSite=Lax; Secure`;
        }
      });
    }
  });
})();

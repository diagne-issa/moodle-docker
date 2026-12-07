(function () {
  const form = document.getElementById("kc-logout-confirm-form");
  const submitButton = form && form.querySelector('[name="confirmLogout"]');
  if (!form || !submitButton) {
    document.documentElement.classList.remove("urdfs-logout-pending");
    return;
  }

  window.setTimeout(function () {
    document.documentElement.classList.remove("urdfs-logout-pending");
  }, 5000);

  if (typeof form.requestSubmit === "function") {
    form.requestSubmit(submitButton);
  } else {
    submitButton.click();
  }
})();

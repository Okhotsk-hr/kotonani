document.querySelectorAll("[data-password-toggle]").forEach((toggle) => {
  const input = document.getElementById(toggle.getAttribute("aria-controls"));
  if (!(input instanceof HTMLInputElement)) return;

  toggle.addEventListener("click", () => {
    const shouldShowPassword = input.type === "password";
    input.type = shouldShowPassword ? "text" : "password";
    toggle.setAttribute("aria-label", shouldShowPassword ? "パスワードを非表示" : "パスワードを表示");
    toggle.setAttribute("aria-pressed", String(shouldShowPassword));
  });
});

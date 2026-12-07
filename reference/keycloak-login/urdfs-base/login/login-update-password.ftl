<#-- login-update-password.ftl -->

<#import "urdfs-layout.ftl" as urdfsLayout>

<#assign urdfsPageTrailingContent>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
          document.querySelectorAll(".password-toggle").forEach(function (button) {
            button.addEventListener("click", function () {
              var targetId = button.getAttribute("data-toggle-target");
              var input = document.getElementById(targetId);
              if (!input) return;

              var showIcon = button.querySelector(".password-toggle-show");
              var hideIcon = button.querySelector(".password-toggle-hide");
              var isPassword = input.type === "password";

              input.type = isPassword ? "text" : "password";
              button.setAttribute("aria-pressed", String(isPassword));
              if (showIcon) showIcon.toggleAttribute("hidden", !isPassword);
              if (hideIcon) hideIcon.toggleAttribute("hidden", isPassword);
            });
          });
        });
    </script>
</#assign>

<@urdfsLayout.pageStart title=msg("updatePasswordPageTitle") pageClass="login-page" showLocale=true />

<div class="login-content">
    <section class="login-left">
        <form class="login-form" id="kc-passwd-update-form" action="${url.loginAction}" method="post">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("updatePasswordHeading")}</h1>
                    <p>${msg("updatePasswordSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-error" role="alert">
                    <span>!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <#if username??>
                <div class="form-group">
                    <label for="username">${msg("username")}</label>
                    <div class="input-wrapper">
                        <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                            <path d="M20 21a8 8 0 0 0-16 0"></path>
                            <circle cx="12" cy="8" r="5"></circle>
                        </svg>
                        <input
                            id="username"
                            name="username"
                            type="text"
                            value="${(username!'')}"
                            readonly
                            disabled
                        >
                    </div>
                </div>
            </#if>

            <div class="form-group">
                <label for="password-new">${msg("passwordNew")}</label>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    <input
                        id="password-new"
                        name="password-new"
                        type="password"
                        autocomplete="new-password"
                        placeholder="${msg("passwordNewPlaceholder")}"
                        autofocus
                        required
                    >
                    <button
                        class="password-toggle"
                        type="button"
                        data-toggle-target="password-new"
                        aria-label="${msg("showPassword")}"
                    >
                        <svg class="password-toggle-show" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg class="password-toggle-hide" aria-hidden="true" focusable="false" viewBox="0 0 24 24" hidden>
                            <path d="M10.58 10.58a2 2 0 0 0 2.83 2.83"></path>
                            <path d="M16.68 16.68A10.94 10.94 0 0 1 12 18c-4.48 0-8.27-2.94-10-7a10.9 10.9 0 0 1 2.25-5.29"></path>
                            <path d="M8.53 5.09A10.94 10.94 0 0 1 12 4.5c4.48 0 8.27 2.94 10 7a10.84 10.84 0 0 1-1.58 2.75"></path>
                            <path d="m2 2 20 20"></path>
                        </svg>
                    </button>
                </div>
                <#if messagesPerField.existsError('password-new')>
                    <p class="login-field-error">${messagesPerField.get('password-new')}</p>
                </#if>
            </div>

            <div class="form-group">
                <label for="password-confirm">${msg("passwordConfirm")}</label>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    <input
                        id="password-confirm"
                        name="password-confirm"
                        type="password"
                        autocomplete="new-password"
                        placeholder="${msg("passwordConfirmPlaceholder")}"
                        required
                    >
                    <button
                        class="password-toggle"
                        type="button"
                        data-toggle-target="password-confirm"
                        aria-label="${msg("showPassword")}"
                    >
                        <svg class="password-toggle-show" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg class="password-toggle-hide" aria-hidden="true" focusable="false" viewBox="0 0 24 24" hidden>
                            <path d="M10.58 10.58a2 2 0 0 0 2.83 2.83"></path>
                            <path d="M16.68 16.68A10.94 10.94 0 0 1 12 18c-4.48 0-8.27-2.94-10-7a10.9 10.9 0 0 1 2.25-5.29"></path>
                            <path d="M8.53 5.09A10.94 10.94 0 0 1 12 4.5c4.48 0 8.27 2.94 10 7a10.84 10.84 0 0 1-1.58 2.75"></path>
                            <path d="m2 2 20 20"></path>
                        </svg>
                    </button>
                </div>
                <#if messagesPerField.existsError('password-confirm')>
                    <p class="login-field-error">${messagesPerField.get('password-confirm')}</p>
                </#if>
            </div>

            <button
                class="login-submit"
                id="kc-password-update"
                name="login"
                type="submit"
            >
                <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <path d="m10 17 5-5-5-5"></path>
                    <path d="M15 12H3"></path>
                </svg>
                <span>${msg("updatePasswordButton")}</span>
            </button>

        </form>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("updatePasswordFeatureLabel")}</span>
                <h2>${msg("updatePasswordFeatureHeadingLineOne")}<br>${msg("updatePasswordFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">
            ${msg("updatePasswordFeatureIntroduction")}
        </p>
        <div class="sso-features">
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("updatePasswordFeatureSecurityTitle")}</strong>
                    <span>${msg("updatePasswordFeatureSecurityDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("updatePasswordFeaturePrivacyTitle")}</strong>
                    <span>${msg("updatePasswordFeaturePrivacyDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd trailingContent=urdfsPageTrailingContent />

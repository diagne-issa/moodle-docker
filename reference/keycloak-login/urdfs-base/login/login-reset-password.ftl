<#-- login-reset-credentials.ftl -->

<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("resetCredentialsPageTitle") pageClass="login-page" />

<div class="login-content">
    <section class="login-left">
        <form class="login-form" id="kc-reset-credentials-form" action="${url.loginAction}" method="post">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        <path d="m14 17 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("resetCredentialsHeading")}</h1>
                    <p>${msg("resetCredentialsSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-error" role="alert">
                    <span>!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <p class="login-description">
                ${msg("resetCredentialsInstructions")}
            </p>

            <div class="form-group">
                <label for="username">${msg("usernameOrEmail")}</label>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <path d="M20 21a8 8 0 0 0-16 0"></path>
                        <circle cx="12" cy="8" r="5"></circle>
                    </svg>
                    <input
                        id="username"
                        name="username"
                        type="text"
                        value="${(auth.attemptedUsername!'')}"
                        autocomplete="username"
                        placeholder="${msg("usernamePlaceholder")}"
                        autofocus
                        required
                    >
                </div>
                <#if messagesPerField.existsError('username')>
                    <p class="login-field-error">${messagesPerField.get('username')}</p>
                </#if>
            </div>

            <button
                class="login-submit"
                id="kc-reset-credentials"
                name="submitAction"
                type="submit"
            >
                <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="M22 2 11 13"></path>
                    <path d="M22 2 15 22 11 13 2 9 22 2z"></path>
                </svg>
                <span>${msg("resetCredentialsButton")}</span>
            </button>

            <div class="login-help" style="margin-top: 20px;">
                <a href="${url.loginUrl}" class="forgot-password" style="font-size: 11px;">
                    &laquo; ${msg("backToLogin")}
                </a>
            </div>

        </form>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("resetFeatureLabel")}</span>
                <h2>${msg("resetFeatureHeadingLineOne")}<br>${msg("resetFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">
            ${msg("resetFeatureIntroduction")}
        </p>
        <div class="sso-features">
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                        <polyline points="22,6 12,13 2,6"></polyline>
                    </svg>
                </div>
                <div>
                    <strong>${msg("resetFeatureEmailTitle")}</strong>
                    <span>${msg("resetFeatureEmailDescription")}</span>
                </div>
            </div>
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("resetFeatureSecurityTitle")}</strong>
                    <span>${msg("resetFeatureSecurityDescription")}</span>
                </div>
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />

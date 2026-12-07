<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("pageTitle") pageClass="login-page" showLocale=true />

<div class="login-content">
    <section class="login-left">
        <form class="login-form" id="kc-form-login" action="${url.loginAction}" method="post">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <circle cx="12" cy="16" r="1"></circle>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("loginHeading")}</h1>
                    <p>${msg("loginSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-error" role="alert">
                    <span>!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <div class="form-group">
                <label for="username">
                    <#if realm.loginWithEmailAllowed>
                        ${msg("usernameOrEmail")}
                    <#else>
                        ${msg("username")}
                    </#if>
                </label>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <path d="M20 21a8 8 0 0 0-16 0"></path>
                        <circle cx="12" cy="8" r="5"></circle>
                    </svg>
                    <input
                        id="username"
                        name="username"
                        type="text"
                        value="${(login.username!'')}"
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

            <div class="form-group">
                <div class="password-label-row">
                    <label for="password">${msg("password")}</label>
                    <#if realm.resetPasswordAllowed>
                        <a class="forgot-password" href="${url.loginResetCredentialsUrl}">
                            ${msg("forgotPassword")}
                        </a>
                    </#if>
                </div>
                <div class="input-wrapper">
                    <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <circle cx="12" cy="16" r="1"></circle>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        placeholder="${msg("passwordPlaceholder")}"
                        required
                    >
                    <button
                        class="password-toggle"
                        id="kc-password-toggle"
                        type="button"
                        aria-label="${msg("showPassword")}"
                        aria-controls="password"
                        aria-pressed="false"
                        data-show-label="${msg("showPassword")}"
                        data-hide-label="${msg("hidePassword")}"
                    >
                        <svg class="password-toggle-show" id="kc-password-show-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" hidden>
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg class="password-toggle-hide" id="kc-password-hide-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                            <path d="M10.58 10.58a2 2 0 0 0 2.83 2.83"></path>
                            <path d="M16.68 16.68A10.94 10.94 0 0 1 12 18c-4.48 0-8.27-2.94-10-7a10.9 10.9 0 0 1 2.25-5.29"></path>
                            <path d="M8.53 5.09A10.94 10.94 0 0 1 12 4.5c4.48 0 8.27 2.94 10 7a10.84 10.84 0 0 1-1.58 2.75"></path>
                            <path d="m2 2 20 20"></path>
                        </svg>
                    </button>
                </div>
                <#if messagesPerField.existsError('password')>
                    <p class="login-field-error">${messagesPerField.get('password')}</p>
                </#if>
            </div>

            <#if realm.rememberMe && !(usernameHidden??)>
                <label class="remember-me" for="rememberMe">
                    <input
                        id="rememberMe"
                        name="rememberMe"
                        type="checkbox"
                        value="on"
                        <#if login.rememberMe?? && login.rememberMe>checked</#if>
                    >
                    <span>${msg("rememberMe")}</span>
                </label>
            </#if>

            <button
                class="login-submit"
                id="kc-login"
                name="login"
                type="submit"
                aria-busy="false"
                data-loading-text="${msg("loginInProgress")}"
            >
                <svg class="login-submit-icon" id="kc-login-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <path d="m10 17 5-5-5-5"></path>
                    <path d="M15 12H3"></path>
                </svg>
                <span class="login-submit-label" id="kc-login-label" aria-live="polite">${msg("loginButton")}</span>
                <span class="login-spinner" id="kc-login-spinner" aria-hidden="true" hidden></span>
            </button>

            <!-- Bouton de connexion Google (Fournisseur d'identité) -->
            <#assign hubClient = client?? && (client.attributes["urdfs.hide.registration.link"]!"false") == "true">
            <#assign publicClient = client?? && (client.attributes["login_theme"]!"") == "urdfs-public">
            <#assign visibleProviders = []>
            <#if social.providers??>
                <#list social.providers as provider>
                    <#if !(hubClient && provider.alias == "google-public") && !(publicClient && provider.alias == "google")>
                        <#assign visibleProviders = visibleProviders + [provider]>
                    </#if>
                </#list>
            </#if>
            <#if visibleProviders?has_content>
                <div class="social-login-separator">
                    <span>${msg("orLoginWith")}</span>
                </div>
                <div class="social-providers">
                    <#list visibleProviders as p>
                        <#if p.alias == "google" || p.alias == "google-public">
                            <@urdfsLayout.googleButton provider=p buttonId="social-${p.alias}" label=msg("socialLoginWith", "Google") />
                        <#else>
                            <a data-urdfs-navigation href="${p.loginUrl}" class="social-btn social-btn-${p.alias}" id="social-${p.alias}">
                                <svg class="social-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                                    <path d="m10 17 5-5-5-5"></path>
                                    <path d="M15 12H3"></path>
                                </svg>
                                <span>${msg("socialLoginWith", p.displayName)}</span>
                            </a>
                        </#if>
                    </#list>
                </div>
            </#if>

            <#if realm.registrationAllowed && (!client?? || (client.attributes["urdfs.hide.registration.link"]!"false") != "true")>
                <div class="registration-link">
                    <span>${msg("registrationPrompt")}</span>
                    <a href="${url.registrationUrl}">${msg("registerLink")}</a>
                </div>
            </#if>
        </form>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("featureLabel")}</span>
                <h2>${msg("featureHeadingLineOne")}<br>${msg("featureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">
            ${msg("featureIntroduction")}
        </p>
        <div class="sso-features">
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                        <path d="M3 9h18"></path>
                        <path d="M9 21V9"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("featurePortalTitle")}</strong>
                    <span>${msg("featurePortalDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.5 3.8 17 5 19 5a1 1 0 0 1 1 1z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("featureSecurityTitle")}</strong>
                    <span>${msg("featureSecurityDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M7 7h10v10"></path>
                        <path d="M7 17 17 7"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("featureAppsTitle")}</strong>
                    <span>${msg("featureAppsDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
        </div>
    </section>
</div>

<#assign urdfsPageTrailingContent>
    <script src="${url.resourcesPath}/js/login.js" defer></script>
</#assign>

<@urdfsLayout.pageEnd trailingContent=urdfsPageTrailingContent />

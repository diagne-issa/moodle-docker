<#-- select-authenticator.ftl -->

<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("selectAuthenticatorPageTitle") pageClass="login-page" showLocale=true />

<div class="login-content">
    <section class="login-left">
        <form class="login-form" id="kc-select-authenticator-form" action="${url.loginAction}" method="post">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        <path d="m14 17 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("selectAuthenticatorHeading")}</h1>
                    <p>${msg("selectAuthenticatorSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-error" role="alert">
                    <span>!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <div class="authenticator-list">
                <#list auth.authenticationSelections as authenticationSelection>
                    <button
                        type="submit"
                        class="authenticator-option"
                        name="authenticationExecution"
                        value="${authenticationSelection.authExecId}"
                    >
                        <div class="authenticator-icon">
                            <#if authenticationSelection.displayName?contains("OTP") || authenticationSelection.displayName?contains("Authenticator")>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect>
                                    <path d="M12 18h.01"></path>
                                </svg>
                            <#else>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                                </svg>
                            </#if>
                        </div>
                        <div class="authenticator-info">
                            <strong>${msg(authenticationSelection.displayName)}</strong>
                            <span>${msg(authenticationSelection.helpText)}</span>
                        </div>
                        <svg class="authenticator-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="m9 18 6-6-6-6"></path>
                        </svg>
                    </button>
                </#list>
            </div>

        </form>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("otpFeatureLabel")}</span>
                <h2>${msg("selectAuthenticatorFeatureHeadingLineOne")}<br>${msg("selectAuthenticatorFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">
            ${msg("selectAuthenticatorFeatureIntroduction")}
        </p>
        <div class="sso-features">
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("otpFeatureSecurityTitle")}</strong>
                    <span>${msg("otpFeatureSecurityDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />

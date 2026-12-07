<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("emailLinkIdpTitle", idpDisplayName) pageClass="login-page" />

<div class="login-content">
    <section class="login-left">
        <div class="login-form">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <rect x="3" y="5" width="18" height="14" rx="2"></rect>
                        <path d="m3 7 9 6 9-6"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("emailLinkIdpHeading", idpDisplayName)}</h1>
                    <p>${msg("emailLinkIdpSubtitle")}</p>
                </div>
            </div>

            <#if message?has_content>
                <div class="login-notice login-notice-warning" role="status">
                    <span aria-hidden="true">!</span>
                    <p>${message.summary}</p>
                </div>
            </#if>

            <p class="login-description">
                ${msg("emailLinkIdp1", idpDisplayName, brokerContext.username, realm.displayName)}
            </p>

            <div class="email-link-actions">
                <p>
                    ${msg("emailLinkIdp2")}
                    <a href="${url.loginAction}" data-urdfs-navigation>${msg("emailLinkIdpResend")}</a>
                    ${msg("emailLinkIdp3")}
                </p>
                <p>
                    ${msg("emailLinkIdp4")}
                    <a href="${url.loginAction}" data-urdfs-navigation>${msg("emailLinkIdpContinue")}</a>
                    ${msg("emailLinkIdp5")}
                </p>
            </div>

            <#if auth?has_content && auth.showTryAnotherWayLink()>
                <form action="${url.loginAction}" method="post">
                    <input name="tryAnotherWay" type="hidden" value="on">
                    <button class="email-link-try-another-way" type="submit">
                        ${msg("tryAnotherWay")}
                    </button>
                </form>
            </#if>

        </div>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("emailLinkIdpFeatureLabel")}</span>
                <h2>${msg("emailLinkIdpFeatureHeadingLineOne")}<br>${msg("emailLinkIdpFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">
            ${msg("emailLinkIdpFeatureIntroduction", idpDisplayName)}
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
                    <strong>${msg("emailLinkIdpFeatureSecurityTitle")}</strong>
                    <span>${msg("emailLinkIdpFeatureSecurityDescription")}</span>
                </div>
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />

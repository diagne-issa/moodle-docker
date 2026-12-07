<#import "urdfs-layout.ftl" as urdfsLayout>

<#assign autoConfirmLogout = client?? && (client.attributes["urdfs.skip.logout.confirmation"]!"false") == "true">
<#assign logoutHeadExtras = "">
<#if autoConfirmLogout>
    <#assign logoutHeadExtras>
        <style>
            html.urdfs-logout-pending body { visibility: hidden; }
        </style>
        <script>
            document.documentElement.classList.add("urdfs-logout-pending");
        </script>
    </#assign>
</#if>

<@urdfsLayout.pageStart title=msg("logoutConfirmPageTitle") pageClass="login-page" showLocale=true headExtras=logoutHeadExtras />

<div class="login-content">
    <section class="login-left">
        <div class="login-form" id="kc-logout-confirm">
            <div class="login-form-header">
                <div class="login-icon">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <path d="M10 17l5-5-5-5"></path>
                        <path d="M15 12H3"></path>
                        <path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"></path>
                    </svg>
                </div>
                <div>
                    <h1>${msg("logoutConfirmHeading")}</h1>
                    <p>${msg("logoutConfirmSubtitle")}</p>
                </div>
            </div>

            <p class="login-description">${msg("logoutConfirmInstructions")}</p>

            <div class="expired-actions">
                <form
                    class="logout-confirm-form"
                    id="kc-logout-confirm-form"
                    action="${url.logoutConfirmAction}"
                    method="post"
                >
                    <input type="hidden" name="session_code" value="${logoutConfirm.code}">
                    <button class="login-submit" name="confirmLogout" id="kc-logout" type="submit">
                        ${msg("logoutConfirmButton")}
                    </button>
                </form>
                <#if autoConfirmLogout>
                    <script src="${url.resourcesPath}/js/logout-auto-confirm.js"></script>
                </#if>

                <#if logoutConfirm.skipLink>
                <#else>
                    <#if (client.baseUrl)?has_content>
                        <a class="info-action expired-continue" href="${client.baseUrl}">
                            <span>${msg("backToApplication")}</span>
                            <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                <path d="M5 12h14"></path>
                                <path d="m12 5 7 7-7 7"></path>
                            </svg>
                        </a>
                    </#if>
                </#if>
            </div>

        </div>

        <@urdfsLayout.support />
    </section>

    <section class="sso-info">
        <div class="sso-info-header">
            <div>
                <span>${msg("logoutFeatureLabel")}</span>
                <h2>${msg("logoutFeatureHeadingLineOne")}<br>${msg("logoutFeatureHeadingLineTwo")}</h2>
            </div>
        </div>
        <p class="sso-description">${msg("logoutFeatureIntroduction")}</p>
        <div class="sso-features">
            <div class="sso-feature">
                <div class="sso-feature-icon" aria-hidden="true">
                    <svg focusable="false" viewBox="0 0 24 24">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <path d="M12 8v4"></path>
                        <path d="M12 16h.01"></path>
                    </svg>
                </div>
                <div>
                    <strong>${msg("logoutFeatureSessionTitle")}</strong>
                    <span>${msg("logoutFeatureSessionDescription")}</span>
                </div>
                <svg class="sso-check" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="m20 6-11 11-5-5"></path>
                </svg>
            </div>
        </div>
    </section>
</div>

<@urdfsLayout.pageEnd />

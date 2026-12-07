<#assign passwordUpdated = message.summary == msg("accountUpdatedMessage") || message.summary == msg("accountPasswordUpdatedMessage")>
<#assign hubClient = client?? && (client.attributes["urdfs.hide.registration.link"]!"false") == "true">
<#assign redirectToHub = hubClient && passwordUpdated && pageRedirectUri?has_content>
<#assign redirectToPasswordSetup = requiredActions?? && requiredActions?size == 1 && requiredActions?seq_contains("UPDATE_PASSWORD") && actionUri?? && actionUri?has_content>

<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("pageTitle") pageClass="login-page info-page" />

<section class="info-content">
    <div class="info-card" id="kc-info-message" role="status" aria-live="polite"<#if redirectToPasswordSetup> data-redirect-url="${actionUri}" data-redirect-delay="2000"<#elseif redirectToHub> data-redirect-url="${pageRedirectUri}"</#if>>
        <div class="info-icon<#if passwordUpdated> info-icon-success</#if>" aria-hidden="true">
            <#if passwordUpdated>
                <svg focusable="false" viewBox="0 0 24 24">
                    <path d="m5 12 4 4L19 6"></path>
                </svg>
            <#else>
                <svg focusable="false" viewBox="0 0 24 24">
                    <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
            </#if>
        </div>

        <div class="info-eyebrow">
            <#if redirectToPasswordSetup>
                ${msg("passwordSetupRedirectHeading")}
            <#elseif messageHeader??>
                ${kcSanitize(msg("${messageHeader}"))?no_esc}
            <#else>
                ${kcSanitize(message.summary)?no_esc}
            </#if>
        </div>

        <p class="info-summary">
            <#if redirectToPasswordSetup>
                ${msg("passwordSetupRedirecting")}
            <#else>
                ${kcSanitize(message.summary)?no_esc}
            </#if>
        </p>
        <#if !redirectToPasswordSetup && requiredActions?? && requiredActions?has_content>
            <ul class="info-required-actions">
                <#list requiredActions as requiredAction>
                    <li>${kcSanitize(msg("requiredAction.${requiredAction}"))?no_esc}</li>
                </#list>
            </ul>
        </#if>

        <#if redirectToPasswordSetup>
            <script src="${url.resourcesPath}/js/redirect-to-application.js" defer></script>
        <#elseif redirectToHub>
            <p class="info-redirect-notice">${msg("redirectingToApplication")}</p>
            <script src="${url.resourcesPath}/js/redirect-to-application.js" defer></script>
        </#if>

        <#if skipLink??>
        <#else>
            <#if actionUri?has_content>
                <a class="info-action" href="${actionUri}">
                    <span><#if redirectToPasswordSetup>${msg("passwordSetupAction")}<#else>${msg("proceedWithAction")}</#if></span>
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <path d="M5 12h14"></path>
                        <path d="m12 5 7 7-7 7"></path>
                    </svg>
                </a>
            <#elseif pageRedirectUri?has_content>
                <a class="info-action" href="${pageRedirectUri}">
                    <span>${msg("backToApplication")}</span>
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <path d="M5 12h14"></path>
                        <path d="m12 5 7 7-7 7"></path>
                    </svg>
                </a>
            <#elseif client?? && client.baseUrl?has_content>
                <a class="info-action" href="${client.baseUrl}">
                    <span>${msg("backToApplication")}</span>
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                        <path d="M5 12h14"></path>
                        <path d="m12 5 7 7-7 7"></path>
                    </svg>
                </a>
            </#if>
        </#if>

    </div>
</section>

<@urdfsLayout.pageEnd />

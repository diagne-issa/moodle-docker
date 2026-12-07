<#macro pageStart title pageClass="login-page" headExtras="" showLocale=false>
    <!doctype html>
    <html lang="${(locale.currentLanguageTag)!'fr'}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>${title}</title>
        <script src="${url.resourcesPath}/js/theme.js"></script>
        <link rel="stylesheet" href="${url.resourcesPath}/css/variables.css">
        <link rel="stylesheet" href="${url.resourcesPath}/css/keycloak-base.css">
        <link rel="stylesheet" href="${url.resourcesPath}/css/login.css">
        <#if (properties.urdfsExtraStyles)?has_content>
            <link rel="stylesheet" href="${url.resourcesPath}/${properties.urdfsExtraStyles}">
        </#if>
        ${headExtras?no_esc}
    </head>
    <body data-loading-text="${msg("actionInProgress")}">
    <main class="${pageClass}">
    <div class="login-background" aria-hidden="true">
        <div class="login-circle login-circle-one"></div>
        <div class="login-circle login-circle-two"></div>
        <div class="login-grid"></div>
    </div>

    <div class="login-container">
    <header class="login-header">
        <#-- Thème avec urdfsBrandLink : le logo renvoie vers l'accueil de l'application. -->
        <#assign brandHref = "">
        <#if (properties.urdfsBrandLink)?has_content && client?? && (client.baseUrl)?has_content>
            <#assign brandHref = client.baseUrl>
        </#if>
        <#if brandHref?has_content><a class="brand" href="${brandHref}"><#else><div class="brand"></#if>
            <div class="brand-mark">
                <img src="${url.resourcesPath}/img/logo.png" alt="Logo URDFS">
            </div>
            <div class="brand-name">
                <strong>URDFS</strong>
                <span>${msg("brandProduct")}</span>
            </div>
        <#if brandHref?has_content></a><#else></div></#if>
        <div class="login-header-actions">
            <div class="institution">
                <span>${msg("institutionName")}</span>
                <span>${msg("institutionCountry")}</span>
            </div>
            <#if showLocale && realm.internationalizationEnabled && locale?? && locale.supported?size gt 1>
                <nav class="login-locale" aria-label="${msg("language")}">
                    <#assign currentLanguage = (locale.currentLanguageTag)!''>
                    <#assign alternateLanguage = "">
                    <#if locale.supported?size == 2 && (currentLanguage == "fr" || currentLanguage == "en")>
                        <#list locale.supported as language>
                            <#if (currentLanguage == "fr" && language.languageTag == "en") || (currentLanguage == "en" && language.languageTag == "fr")>
                                <#assign alternateLanguage = language>
                            </#if>
                        </#list>
                    </#if>
                    <#if alternateLanguage?is_hash>
                        <a class="login-locale-toggle" href="${alternateLanguage.url}" hreflang="${alternateLanguage.languageTag}" data-language-target="${alternateLanguage.languageTag}"
                           aria-label="${msg("switchToLanguage", alternateLanguage.label)}" title="${msg("switchToLanguage", alternateLanguage.label)}">${alternateLanguage.languageTag?upper_case}</a>
                    <#else>
                        <#list locale.supported as language>
                            <a href="${language.url}" lang="${language.languageTag}"<#if language.languageTag == currentLanguage> aria-current="true"</#if>>${language.label}</a>
                        </#list>
                    </#if>
                </nav>
            </#if>
            <button type="button" class="theme-toggle" id="theme-toggle"
                data-light-label="${msg("themeLight")}" data-dark-label="${msg("themeDark")}"
                aria-label="${msg("themeDark")}" title="${msg("themeDark")}">
                <svg class="theme-icon-moon" aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13z"></path></svg>
                <svg class="theme-icon-sun" aria-hidden="true" focusable="false" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"></path></svg>
            </button>
        </div>
    </header>
</#macro>

<#macro googleButton provider buttonId label>
    <a data-urdfs-navigation href="${provider.loginUrl}" class="social-btn social-btn-${provider.alias}" id="${buttonId}">
        <svg class="social-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
        </svg>
        <span>${label}</span>
    </a>
</#macro>

<#macro support>
    <div class="login-help">
        <span>${msg("helpPrompt")}</span>
        <button type="button" onclick="console.log('Ouverture du support')">
            ${msg("contactSupport")}
            <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                <path d="M5 12h14"></path>
                <path d="m12 5 7 7-7 7"></path>
            </svg>
        </button>
    </div>
</#macro>

<#macro pageEnd trailingContent="">
    <footer class="login-footer">
        <div>
            <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.5 3.8 17 5 19 5a1 1 0 0 1 1 1z"></path>
                <path d="m9 12 2 2 4-4"></path>
            </svg>
            <span>${msg("securePlatform")}</span>
        </div>
        <span>${msg("copyright")}</span>
        <div class="footer-links">
            <a href="https://urdfs.sn">${msg("institutionWebsite")}</a>
        </div>
    </footer>

    </div>
    </main>
    ${trailingContent?no_esc}
    <script src="${url.resourcesPath}/js/form-loading.js" defer></script>
    </body>
    </html>
</#macro>

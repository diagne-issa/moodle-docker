<#-- login-update-profile.ftl -->

<#import "urdfs-layout.ftl" as urdfsLayout>

<@urdfsLayout.pageStart title=msg("updateProfilePageTitle") pageClass="login-page" />


            <div class="login-content">
                <section class="login-left">
                    <form class="login-form" id="kc-update-profile-form" action="${url.loginAction}" method="post">
                        <#assign emailValue = "">
                        <#assign firstNameValue = "">
                        <#assign lastNameValue = "">
                        <#list profile.attributes as attribute>
                            <#if attribute.name == "email">
                                <#assign emailValue = attribute.value!''>
                            <#elseif attribute.name == "firstName">
                                <#assign firstNameValue = attribute.value!''>
                            <#elseif attribute.name == "lastName">
                                <#assign lastNameValue = attribute.value!''>
                            </#if>
                        </#list>

                        <div class="login-form-header">
                            <div class="login-icon">
                                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                    <path d="M20 21a8 8 0 0 0-16 0"></path>
                                    <circle cx="12" cy="8" r="5"></circle>
                                </svg>
                            </div>
                            <div>
                                <h1>${msg("updateProfileHeading")}</h1>
                                <p>${msg("updateProfileSubtitle")}</p>
                            </div>
                        </div>

                        <#if message?has_content>
                            <div class="login-error" role="alert">
                                <span>!</span>
                                <p>${message.summary}</p>
                            </div>
                        </#if>

                        <p class="login-description">
                            ${msg("updateProfileInstructions")}
                        </p>
                        <!-- Email -->
                        <div class="form-group">
                            <label for="email">${msg("email")} <span class="kc-required">*</span></label>
                            <div class="input-wrapper">
                                <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                    <polyline points="22,6 12,13 2,6"></polyline>
                                </svg>
                                <input
                                    id="email"
                                    name="email"
                                    type="email"
                                    value="${emailValue}"
                                    autocomplete="email"
                                    placeholder="${msg("emailPlaceholder")}"
                                    required
                                >
                            </div>
                            <#if messagesPerField.existsError('email')>
                                <p class="login-field-error">${messagesPerField.get('email')}</p>
                            </#if>
                        </div>

                        <!-- First Name -->
                        <div class="form-group">
                            <label for="firstName">${msg("firstName")} <span class="kc-required">*</span></label>
                            <div class="input-wrapper">
                                <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                    <path d="M20 21a8 8 0 0 0-16 0"></path>
                                    <circle cx="12" cy="8" r="5"></circle>
                                </svg>
                                <input
                                    id="firstName"
                                    name="firstName"
                                    type="text"
                                    value="${firstNameValue}"
                                    autocomplete="given-name"
                                    placeholder="${msg("firstNamePlaceholder")}"
                                    required
                                >
                            </div>
                            <#if messagesPerField.existsError('firstName')>
                                <p class="login-field-error">${messagesPerField.get('firstName')}</p>
                            </#if>
                        </div>

                        <!-- Last Name -->
                        <div class="form-group">
                            <label for="lastName">${msg("lastName")} <span class="kc-required">*</span></label>
                            <div class="input-wrapper">
                                <svg class="input-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                    <path d="M20 21a8 8 0 0 0-16 0"></path>
                                    <circle cx="12" cy="8" r="5"></circle>
                                </svg>
                                <input
                                    id="lastName"
                                    name="lastName"
                                    type="text"
                                    value="${lastNameValue}"
                                    autocomplete="family-name"
                                    placeholder="${msg("lastNamePlaceholder")}"
                                    required
                                >
                            </div>
                            <#if messagesPerField.existsError('lastName')>
                                <p class="login-field-error">${messagesPerField.get('lastName')}</p>
                            </#if>
                        </div>

                        <button
                            class="login-submit"
                            name="login"
                            type="submit"
                        >
                            <svg class="login-submit-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                                <path d="m10 17 5-5-5-5"></path>
                                <path d="M15 12H3"></path>
                            </svg>
                            <span>${msg("updateProfileButton")}</span>
                        </button>
                    </form>

                    <@urdfsLayout.support />
                </section>

                <section class="sso-info">
                    <div class="sso-info-header">
                        <div>
                            <span>${msg("updateProfileFeatureLabel")}</span>
                            <h2>${msg("updateProfileFeatureHeadingLineOne")}<br>${msg("updateProfileFeatureHeadingLineTwo")}</h2>
                        </div>
                    </div>
                    <p class="sso-description">
                        ${msg("updateProfileFeatureIntroduction")}
                    </p>
                    <div class="sso-features">
                        <div class="sso-feature">
                            <div class="sso-feature-icon" aria-hidden="true">
                                <svg focusable="false" viewBox="0 0 24 24">
                                    <path d="M20 21a8 8 0 0 0-16 0"></path>
                                    <circle cx="12" cy="8" r="5"></circle>
                                </svg>
                            </div>
                            <div>
                                <strong>${msg("updateProfileFeatureTitle")}</strong>
                                <span>${msg("updateProfileFeatureDescription")}</span>
                            </div>
                        </div>
                    </div>
                </section>
            </div>


<@urdfsLayout.pageEnd />

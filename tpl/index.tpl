<!DOCTYPE html>
<html lang="zh-CN" class="mdui-theme-light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, shrink-to-fit=no"/>
    <meta name="renderer" content="webkit"/>
    <title>{~ $title} - 安装向导</title>

    <link rel="stylesheet" href="/static/bundle?file=framework/icons/fonts.css,framework/libs/mdui.css,framework/base.css,framework/utils/Loading.css&type=css&v={$__v}">

    <style>
        :root {
            --install-overlay: rgba(0, 0, 0, 0.58);
            --install-overlay-on: rgba(var(--mdui-color-on-primary-light), 0.88);
        }

        .mdui-theme-light {
            --install-overlay: rgba(0, 0, 0, 0.38);
        }

        .mdui-theme-dark {
            --install-overlay: rgba(0, 0, 0, 0.58);
        }

        @media (prefers-color-scheme: light) {
            .mdui-theme-auto {
                --install-overlay: rgba(0, 0, 0, 0.38);
            }
        }

        @media (prefers-color-scheme: dark) {
            .mdui-theme-auto {
                --install-overlay: rgba(0, 0, 0, 0.58);
            }
        }

        body {
            background-image: url('https://api.ankio.net/bing');
            background-size: cover;
            background-attachment: fixed;
            background-position: center;
            min-height: 100vh;
            position: relative;
            margin: 0;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background: var(--install-overlay);
            pointer-events: none;
            z-index: 1;
        }

        .install-container {
            position: relative;
            z-index: 2;
        }

        .install-card {
            max-width: 520px;
        }

        .wizard-panel {
            display: none;
        }

        .wizard-panel.active {
            display: block;
        }

        .agreement-text {
            max-height: 240px;
            white-space: pre-wrap;
            line-height: 1.6;
        }

        .install-fields mdui-text-field,
        .install-fields mdui-select {
            display: block;
            width: 100%;
        }

        .wizard-actions mdui-button {
            flex: 1;
        }

        .overlay-text {
            color: var(--install-overlay-on);
        }

        .copyright a {
            color: inherit;
            text-decoration: none;
        }

        .copyright a:hover {
            text-decoration: underline;
        }

        .settings-fab {
            right: 1rem;
            bottom: 1rem;
        }

        .settings-fab mdui-menu {
            background: transparent;
            border: 0;
            box-shadow: none;
            width: unset;
            max-width: unset;
            min-width: unset;
        }
    </style>
</head>
<body>

<div class="install-container d-flex flex-col items-center justify-center min-h-screen py-4 px-3">
    <mdui-card variant="filled" class="install-card p-4 w-full">
        <div class="text-center mb-4">
            <div class="headline-small font-bold">{~ $title} 安装向导</div>
            <div class="body-small text-on-surface-variant mt-2" id="stepSubtitle">先完成环境检查</div>
        </div>

        <div class="d-flex justify-between items-center gap-2 mb-2">
            <span class="body-small text-on-surface-variant" id="stepLabel">步骤 1 / 1</span>
            <span class="body-small text-on-surface-variant" id="stepTitle">环境检查</span>
        </div>
        <mdui-linear-progress class="mb-4" id="stepProgress" value="0" max="100"></mdui-linear-progress>

        <form id="installForm" data-env-ok="{if $env_ok}1{else}0{/if}">
            {* 环境检查 *}
            <div class="wizard-panel active" data-title="环境检查" data-type="env">
                {if $env_ok}
                <div class="body-medium mb-3">环境检查通过，可以继续。</div>
                {else}
                <div class="body-medium text-error mb-3">环境检查未通过，请修复下列必选项后重试。</div>
                {/if}

                <div class="rounded-lg bg-surface-container p-2">
                    {foreach $env.items as $item}
                    <div class="d-flex items-center justify-between gap-3 p-2">
                        <div class="flex-1">
                            <div class="body-medium">
                                {$item.name}
                                {if !$item.required}
                                <span class="badge badge-sm badge-neutral ml-1">可选</span>
                                {/if}
                            </div>
                            <div class="body-small text-on-surface-variant mt-1">{$item.detail}</div>
                        </div>
                        {if $item.pass}
                        <span class="badge badge-sm badge-success">通过</span>
                        {elseif $item.required}
                        <span class="badge badge-sm badge-error">失败</span>
                        {else}
                        <span class="badge badge-sm badge-neutral">未装</span>
                        {/if}
                    </div>
                    {if !$item@last}
                    <mdui-divider></mdui-divider>
                    {/if}
                    {/foreach}
                </div>
            </div>

            {* 服务条款 *}
            {if !empty($config.agreement)}
            <div class="wizard-panel" data-title="服务条款" data-type="agreement">
                <div class="body-medium mb-3">请阅读并同意以下条款后继续。</div>
                <div class="agreement-text rounded-lg bg-surface-container p-3 mb-3 body-small text-on-surface-variant overflow-auto">{$config.agreement}</div>
                <mdui-checkbox name="agree_terms" value="1" required>
                    我已阅读并同意上述条款
                </mdui-checkbox>
            </div>
            {/if}

            {* 配置步骤 *}
            {if !empty($config.steps)}
            {foreach $config.steps as $stepName => $step}
            <div class="wizard-panel" data-title="{$stepName}" data-type="config">
                {if $step.action == 'read_admin'}
                <div class="body-small text-on-surface-variant mb-3">安装完成后将自动创建管理员账号，并在结果中展示初始密码。</div>
                {/if}

                {if !empty($step.fields)}
                <div class="install-fields d-flex flex-col gap-3">
                    {foreach $step.fields as $path => $field}
                        {if $field.type == 'select'}
                            <mdui-select
                                name="{$field.name}"
                                label="{$field.title}"
                                value="{$field.default}"
                                helper="{$field.desc}"
                                {if $field.required}required{/if}
                                {if $field.disabled}disabled{/if}>
                                {foreach $field.options as $optVal => $optLabel}
                                    <mdui-menu-item value="{$optVal}">{$optLabel}</mdui-menu-item>
                                {/foreach}
                            </mdui-select>
                            {if $field.disabled}
                            <input type="hidden" name="{$field.name}" value="{$field.default}">
                            {/if}
                        {elseif $field.type == 'checkbox'}
                            <mdui-checkbox
                                name="{$field.name}"
                                value="1"
                                {if $field.default}checked{/if}
                                {if $field.disabled}disabled{/if}>
                                {$field.title}
                            </mdui-checkbox>
                        {else}
                            <mdui-text-field
                                name="{$field.name}"
                                label="{$field.title}"
                                type="{if $field.type == 'password'}password{else}text{/if}"
                                value="{$field.default}"
                                helper="{$field.desc}"
                                {if $field.type == 'password'}toggle-password{/if}
                                {if $field.required}required{/if}
                                {if $field.disabled}disabled{/if}>
                            </mdui-text-field>
                            {if $field.disabled}
                            <input type="hidden" name="{$field.name}" value="{$field.default}">
                            {/if}
                        {/if}
                    {/foreach}
                </div>
                {/if}
            </div>
            {/foreach}
            {/if}
        </form>

        <div class="wizard-actions d-flex gap-2 mt-4">
            <mdui-button id="btnPrev" variant="tonal" icon="arrow_back" style="display:none;">上一步</mdui-button>
            <mdui-button id="btnNext" variant="filled" icon="arrow_forward" {if !$env_ok}disabled{/if}>下一步</mdui-button>
            <mdui-button id="btnRetry" variant="tonal" icon="refresh" style="{if $env_ok}display:none;{/if}">重新检查</mdui-button>
            <mdui-button id="btnInstall" form="installForm" type="submit" variant="filled" icon="rocket_launch" style="display:none;">开始安装</mdui-button>
        </div>
    </mdui-card>

    <div class="copyright overlay-text body-small text-center mt-3">
        <p>© {date('Y')} <a href="https://ankio.net" target="_blank">Ankio</a>. All rights reserved.</p>
    </div>
</div>

<div class="settings-fab position-fixed z-100 d-flex flex-col">
    <mdui-dropdown>
        <mdui-fab icon="settings" slot="trigger"></mdui-fab>
        <mdui-menu>
            <theme-switcher class="mb-2"></theme-switcher>
        </mdui-menu>
    </mdui-dropdown>
</div>

<script src="/static/bundle?file=framework/libs/vhcheck.min.js,framework/libs/mdui.global.min.js,framework/bootloader.js,framework/utils/Loading.js,framework/utils/Logger.js,framework/utils/Loader.js,framework/utils/Event.js,framework/utils/Toaster.js,framework/utils/Form.js,framework/utils/Request.js,framework/theme/ThemeSwitcher.js,framework/language/NodeUtils.js,framework/language/TranslateUtils.js,framework/language/Language.js,framework/utils/Layer.js&type=js&v={$__v}"></script>
<script id="script" src="/installer/static/js/index.js?v={$__v}"></script>
</body>
</html>

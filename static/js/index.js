window.pageLoadFiles = [
    'Form',
    'Request',
    'Toaster',
    'Layer',
];

window.pageOnLoad = function () {
    const $form = $('#installForm');
    if ($form.length === 0) {
        return false;
    }

    const envOk = $form.attr('data-env-ok') === '1';
    const $panels = $('.wizard-panel');
    const total = $panels.length;
    let current = 0;

    const $btnPrev = $('#btnPrev');
    const $btnNext = $('#btnNext');
    const $btnRetry = $('#btnRetry');
    const $btnInstall = $('#btnInstall');
    const $stepLabel = $('#stepLabel');
    const $stepTitle = $('#stepTitle');
    const $stepProgress = $('#stepProgress');
    const $stepSubtitle = $('#stepSubtitle');

    const SUBTITLE = {
        env: '先完成环境检查',
        agreement: '请阅读并同意服务条款',
        config: '按步骤填写配置',
    };

    function currentType() {
        return $panels.eq(current).attr('data-type') || 'config';
    }

    function isEnvStep() {
        return currentType() === 'env';
    }

    function validateStep(index) {
        const panel = $panels[index];
        if (!panel) {
            return true;
        }
        return $.form.validate(panel);
    }

    function setVisible($el, visible) {
        $el.css('display', visible ? '' : 'none');
    }

    function render() {
        $panels.removeClass('active');
        $panels.eq(current).addClass('active');

        const $panel = $panels.eq(current);
        const title = $panel.attr('data-title') || '';
        const type = currentType();
        const isFirst = current === 0;
        const isLast = current === total - 1;

        $stepLabel.text('步骤 ' + (current + 1) + ' / ' + total);
        $stepTitle.text(title);
        $stepProgress.val(total <= 1 ? 100 : Math.round((current / (total - 1)) * 100));
        $stepSubtitle.text(SUBTITLE[type] || SUBTITLE.config);

        setVisible($btnPrev, !isFirst);
        setVisible($btnRetry, isEnvStep() && !envOk);

        if (isEnvStep() && !envOk) {
            setVisible($btnNext, false);
            setVisible($btnInstall, false);
            return;
        }

        if (isLast) {
            setVisible($btnNext, false);
            setVisible($btnInstall, true);
            return;
        }

        setVisible($btnNext, true);
        setVisible($btnInstall, false);
    }

    function goNext() {
        if (isEnvStep() && !envOk) {
            $.toaster.error('环境检查未通过');
            return;
        }
        if (!validateStep(current)) {
            return;
        }
        if (current < total - 1) {
            current += 1;
            render();
        }
    }

    function goPrev() {
        if (current > 0) {
            current -= 1;
            render();
        }
    }

    function finishInstall(info) {
        if (info.username || info.password) {
            const lines = [
                '安装完成',
                '管理员账号: ' + (info.username || 'admin'),
                '管理员密码: ' + (info.password || '（请查看 runtime/admin_password.txt）'),
            ];
            $.layer.alert({
                title: '安装完成',
                msg: lines.join('<br>'),
                yes: function () {
                    location.href = info.redirect || '/login';
                },
            });
            return;
        }

        $.toaster.success('安装完成');
        setTimeout(function () {
            location.href = info.redirect || '/';
        }, 800);
    }

    $btnPrev.on('click', goPrev);
    $btnNext.on('click', goNext);
    $btnRetry.on('click', function () {
        location.reload();
    });

    render();

    $.form.submit('#installForm', {
        beforeSubmit: function () {
            if (!envOk) {
                $.toaster.error('环境检查未通过，无法安装');
                return false;
            }

            for (let i = 0; i < total; i++) {
                if (!validateStep(i)) {
                    current = i;
                    render();
                    return false;
                }
            }
            return true;
        },
        callback: function (data) {
            $form.showLoading('正在安装...');

            $.request.postForm('/installer/save', data,
                function (res) {
                    $form.closeLoading();
                    if (res.code !== 200) {
                        $.toaster.error(res.msg || '安装失败');
                        return;
                    }
                    finishInstall(res.data || {});
                },
                function () {
                    $form.closeLoading();
                }
            );

            return false;
        },
    });

    window.pageOnUnLoad = function () {
    };

    return false;
};

// 独立安装页（非 PJAX）：手动触发生命周期
$.loader(window.pageLoadFiles, function () {
    if (typeof window.pageOnLoad === 'function') {
        window.pageOnLoad();
    }
    if (window.mainAppLoading) {
        window.mainAppLoading.close();
    }
});

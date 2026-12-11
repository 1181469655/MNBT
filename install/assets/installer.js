// 安装向导脚本（R23 抽离自 install/index.php）
// 流程：欢迎 → 许可协议 → 环境监测（首步硬校验：PHP>=8.2、必需扩展、目录可写）
//      → 数据库 → 站点与管理员 → 安装模式 → 完成
// 与后端契约：install.api.php 的 index/system/database_info_wire/check_upgrade/repair/install
let curr_index=1;
const MAX_INDEX=6;
const COUNT_INDEX=7;
let siteConfigCache={};
const NEXT_BTN_FUN={
    //禁用下一步按钮
    disabled: ()=>{
        $('#btn-install-next').prop('disabled',true);
    },
    //取消禁用下一步按钮
    removeDisabled: ()=>{
        $('#btn-install-next').prop('disabled',false).html(curr_index!==1?'下一步 →':'开始安装 →');
    },
    //按钮显示加载信息并禁用
    loading: (msg)=>{
        $('#btn-install-next').prop('disabled',true).html(msg || '加载中...');
    },
    //显示提示
    TipsShow:(msg)=>{
        $('.next-tips').show().children('span').html(msg).parents('div.mt-auto').removeClass('justify-end').addClass('justify-between');
    },
    //禁用提示
    TipsHide:()=>{
        $('.next-tips').hide().parents('div.mt-auto').removeClass('justify-between').addClass('justify-end');
    }
}

//初始化
$(async ()=>{
    refresh();
    $(`#content-page-main>div:eq(${curr_index-1})`).addClass('page-active');
    $('body.d-none').removeClass('d-none');
    let info=await request('index');
    if(info.data){
        $('.mn-vs').html(info.data.vs);
        if(info.data.is_install){
            $('.mn-install-lock').removeClass('d-none');
            NEXT_BTN_FUN.loading('您已安装！');
        }
    }
});

const refresh=()=>{
    NEXT_BTN_FUN.TipsHide();
    $(`.install-page-num>div.curr-page-active`).removeClass('curr-page-active');
    $(`.install-page-num>div:eq(${curr_index-1})`).addClass('curr-page-active');

    let progress=Math.floor(((curr_index-1)/(COUNT_INDEX-1))*100);
    $('.progress-bar-anim').css('width',`${progress}%`);
    $('.progress-text>span:first,.progress-text-info').html(`步骤 ${curr_index} / 7`);
    $('.progress-text>span:last').html(`${progress}%`);
    let btn_text_arr={
        1:'开始安装 →',
        6:'完成安装 →',
    };
    let btn=$("#btn-install-next");
    btn.html(btn_text_arr[curr_index] || '下一步 →');
    if(curr_index===7)btn.hide();
    else btn.show();
}

//点击下一页按钮
$('#btn-install-next').on('click', async function() {
    if (curr_index>MAX_INDEX)return;
    NEXT_BTN_FUN.disabled();

    //提交数据库配置信息
    if (curr_index===4){
        let data={};
        let inputTotal=$(".form-database input").each(function () {
            let ts=$(this);
            let val=$(this).val();
            if (val === '') return false;
            data[ts.attr('id')]=val;
        }).length;
        if (Object.keys(data).length<inputTotal) {
            return NEXT_BTN_FUN.TipsShow('请将表单填写完整，表单可下滑');
        }
        NEXT_BTN_FUN.loading('连接中....');
        data.php_risk_ack=isPhpRiskAcked()?'1':'0';
        let result = await request('database_info_wire',data);
        if (result.code!==1){
            NEXT_BTN_FUN.removeDisabled();
            return NEXT_BTN_FUN.TipsShow(result.msg);
        }
        if(result.data.in_table){
            console.log('[安装检测] 发现已有数据表', result.data);
            $('.new-install-select').removeClass('d-none');
            $('.new-install-tip').addClass('d-none');
            NEXT_BTN_FUN.disabled();
            NEXT_BTN_FUN.TipsShow('正在检测更新项...');
            let upgradeInfo = await request('check_upgrade');
            console.log('[升级检测] 结果:', upgradeInfo);
            if(upgradeInfo.code === 1 && upgradeInfo.data){
                if(upgradeInfo.data.need_upgrade){
                    let detail = [];
                    if(upgradeInfo.data.missing_tables && upgradeInfo.data.missing_tables.length>0){
                        detail.push('缺'+upgradeInfo.data.missing_tables.length+'张表');
                    }
                    if(upgradeInfo.data.missing_columns && upgradeInfo.data.missing_columns.length>0){
                        detail.push('缺'+upgradeInfo.data.missing_columns.length+'个字段');
                    }
                    $('.mn-upgrade-detail').text(detail.length>0 ? '（'+detail.join('，')+'）' : '');
                    $('.mn-upgrade').parent().show();
                    $('.mn-repair').parent().show();
                } else {
                    console.log('[升级检测] 数据完整，无需升级');
                    $('.mn-upgrade-detail').text('（当前已是 '+$('.mn-vs:first').text()+'，无需升级）');
                    $('.mn-upgrade').parent().show();
                    $('.mn-repair').parent().show();
                }
            } else {
                console.warn('[升级检测] 检测失败，显示全部选项', upgradeInfo);
                $('.mn-upgrade').parent().show();
                $('.mn-repair').parent().show();
            }
            NEXT_BTN_FUN.TipsShow('请在上方选择一个操作方式');
        } else {
            console.log('[安装检测] 全新数据库，无旧表');
            $('.new-install-select').addClass('d-none');
            $('.new-install-tip').removeClass('d-none');
        }
    }else if(curr_index===5){
        let siteCheck=validateSiteForm(true);
        if(!siteCheck.ok){
            NEXT_BTN_FUN.removeDisabled();
            return NEXT_BTN_FUN.TipsShow(siteCheck.msg);
        }
        siteConfigCache=siteCheck.data;
    }else if(curr_index===6){
        let install_mode = 'install';
        let repair_only = false;
        if(!$('.new-install-select').hasClass('d-none')){
            if($('.mn-upgrade.use-terms').hasClass('terms-yes')){
                install_mode = 'upgrade';
            } else if($('.mn-repair.use-terms').hasClass('terms-yes')){
                install_mode = 'upgrade';
                repair_only = true;
            } else if($('.mn-new-install.use-terms').hasClass('terms-yes')){
                install_mode = 'install';
            } else {
                install_mode = 'skip';
            }
        }
        if(repair_only){
            NEXT_BTN_FUN.loading('修复中...');
            let result = await request('repair');
            if(result.code!==1){
                NEXT_BTN_FUN.removeDisabled();
                return NEXT_BTN_FUN.TipsShow(result.msg);
            }
            $('.install-admin-user').text(siteConfigCache.admin_user || '（保持原设置）');
            $('.install-admin-pwd').text('（保持原设置）');
            $('.install-site-name').text(siteConfigCache.site_name || '—');
            next(curr_index++);
            refresh();
            if (curr_index===6)NEXT_BTN_FUN.removeDisabled();
            return;
        }
        NEXT_BTN_FUN.loading(install_mode==='upgrade'?'升级中...':'安装中...');
        let payload=Object.assign({
            install_mode: install_mode,
            php_risk_ack: isPhpRiskAcked()?'1':'0'
        }, siteConfigCache);
        let result = await request('install', payload);
        if(result.code!==1){
            NEXT_BTN_FUN.removeDisabled();
            return NEXT_BTN_FUN.TipsShow(result.msg);
        }
        if(result.data && result.data.verify && !result.data.verify.ok){
            console.warn('[完成校验]', result.data.verify.msg);
        }
        $('.install-admin-user').text(siteConfigCache.admin_user || 'admin');
        $('.install-admin-pwd').text(siteConfigCache.admin_pwd || '（已设置）');
        $('.install-site-name').text(siteConfigCache.site_name || '—');
    }
    //进入下一页
    next(curr_index++);
    refresh();
    if (curr_index===6){
        if(!$('.new-install-select').hasClass('d-none') && !$('.mn-upgrade.use-terms').hasClass('terms-yes') && !$('.mn-repair.use-terms').hasClass('terms-yes') && !$('.mn-new-install.use-terms').hasClass('terms-yes')){
            NEXT_BTN_FUN.disabled();
            NEXT_BTN_FUN.TipsShow('请在上方选择一个操作方式');
        } else {
            NEXT_BTN_FUN.removeDisabled();
        }
    }
    else if (curr_index===5){
        NEXT_BTN_FUN.TipsShow('请填写站点信息与管理员账号');
        checkSiteFormValidation();
    }
    else if (curr_index===4)NEXT_BTN_FUN.TipsShow('您必须将表单填写完整后才能继续安装，表单可下滑');
    else if (curr_index===3)await systemCheck();
    else if (curr_index===2) NEXT_BTN_FUN.TipsShow('您必须同意许可协议才能继续安装');
});


//进入到下一页（先移除旧面板激活态，避免多个面板同时在文档流中堆积）
const next=(index)=>{
    let currDom=$('#content-page-main>div.page-active');
    let nextDom=$(`#content-page-main>div:eq(${index})`);
    currDom.removeClass('page-active').css('animation-name','exit');
    nextDom.css('animation-name','entry').addClass('page-active');
}

const request=async (action,data={})=>{
    try{
        return await $.ajax({
            url: './install.api.php?action='+action,
            type: 'POST',
            data: data,
            dataType: 'json',
        }).then((data)=>{
            if (data.redirect!==null){
                if (data.redirect!==curr_index){
                    NEXT_BTN_FUN.TipsShow(data.msg);
                    setTimeout(()=>{
                        alert(data.msg)
                        window.location.reload();
                    },1000)
                }
            }
            return data;
        });
    }catch(error){
        console.log(error);
        NEXT_BTN_FUN.TipsShow('安装模块异常，请联系官方，QQ群：994752422');
        alert('安装模块异常，请联系官方，QQ群：994752422');
        return {code: -1, msg: '网络异常，请刷新重试'};
    }
}

//协议相关监听
$('.use-terms').on('click', function() {
    let thisClass=$(this);
    // 安装类型按钮：互斥选择（选升级则取消重装，选重装则取消升级）
    if(thisClass.hasClass('mn-upgrade') || thisClass.hasClass('mn-repair') || thisClass.hasClass('mn-new-install')){
        if(thisClass.hasClass('terms-yes')) {
            thisClass.removeClass('terms-yes');
            NEXT_BTN_FUN.disabled();
            NEXT_BTN_FUN.TipsShow('请在上方选择一个操作方式');
        } else {
            $('.install-type-btn .use-terms').removeClass('terms-yes');
            thisClass.addClass('terms-yes');
            NEXT_BTN_FUN.removeDisabled();
            NEXT_BTN_FUN.TipsHide();
        }
        return;
    }
    // PHP 未修复 php2shell 的风险确认：与许可协议同一套勾选机制，勾选后才放开下一步
    if(thisClass.hasClass('php-risk-ack')){
        thisClass.toggleClass('terms-yes');
        if(thisClass.hasClass('terms-yes')){
            // 勾选只代表"已知悉风险"，其他阻断项（如缺 curl）仍要拦着下一步
            if ($('.install-system-info>div.no').length<=0){
                NEXT_BTN_FUN.removeDisabled();
                NEXT_BTN_FUN.TipsHide();
            } else {
                NEXT_BTN_FUN.TipsShow('PHP 风险已确认，但上方仍有不支持的必需项，请先处理');
            }
        } else {
            NEXT_BTN_FUN.disabled();
            NEXT_BTN_FUN.TipsShow('请勾选「我已知悉当前 PHP 未修复 php2shell，风险自负，继续安装」后才能继续');
        }
        return;
    }
    if(thisClass.hasClass('terms-yes')) {
        thisClass.removeClass('terms-yes').next().removeClass('d-none');
        if (thisClass.hasClass('must')) {
            NEXT_BTN_FUN.disabled();
            NEXT_BTN_FUN.TipsShow('您必须同意许可协议才能继续安装');
        }
    }else{
        thisClass.addClass('terms-yes').next().addClass('d-none');
        if (thisClass.hasClass('must')) {
            NEXT_BTN_FUN.removeDisabled();
            NEXT_BTN_FUN.TipsHide();
        }
    }
});

const checkFormValidation = function() {
    let isAllFilled = true;
    $(".form-database input").each(function () {
        if ($(this).val() === '') {
            isAllFilled = false;
            return false;
        }
    });
    if (isAllFilled) {
        NEXT_BTN_FUN.removeDisabled();
        NEXT_BTN_FUN.TipsHide();
        $('.next-tips').hide();
    } else {
        NEXT_BTN_FUN.disabled();
        $('.next-tips').show();
        NEXT_BTN_FUN.TipsShow('您必须将表单填写完整后才能继续安装，表单可下滑');
    }
    return isAllFilled;
};

$(".form-database input").on("change input", checkFormValidation);

const validateSiteForm = function(strict) {
    let site_name=($('#site_name').val()||'').trim();
    let site_qq=($('#site_qq').val()||'').trim();
    let site_gg=($('#site_gg').val()||'').trim();
    let admin_user=($('#admin_user').val()||'').trim();
    let admin_pwd=$('#admin_pwd').val()||'';
    let admin_pwd2=$('#admin_pwd2').val()||'';
    if(!site_name) return {ok:false, msg:'请填写控制面板名称'};
    if(!admin_user) return {ok:false, msg:'请填写管理员账号'};
    if(admin_user.length<3) return {ok:false, msg:'管理员账号至少 3 位'};
    if(!/^[a-zA-Z0-9_\u4e00-\u9fa5-]+$/.test(admin_user)) return {ok:false, msg:'管理员账号含非法字符'};
    if(admin_pwd.length<6) return {ok:false, msg:'管理员密码至少 6 位'};
    if(admin_pwd!==admin_pwd2) return {ok:false, msg:'两次输入的密码不一致'};
    if(site_qq && !/^\d{5,15}$/.test(site_qq)) return {ok:false, msg:'QQ 号格式不正确'};
    return {
        ok:true,
        data:{site_name, site_qq, site_gg, admin_user, admin_pwd}
    };
};

const checkSiteFormValidation = function() {
    if(curr_index!==5) return;
    let r=validateSiteForm(true);
    if(r.ok){
        NEXT_BTN_FUN.removeDisabled();
        NEXT_BTN_FUN.TipsHide();
    }else{
        NEXT_BTN_FUN.disabled();
        NEXT_BTN_FUN.TipsShow(r.msg);
    }
    return r.ok;
};

$(".form-site input, .form-site textarea").on("change input", checkSiteFormValidation);

//PHP 风险确认勾选状态（与许可协议同一套 use-terms / terms-yes 机制）
const isPhpRiskAcked=()=>$('.php-risk-ack.use-terms').hasClass('terms-yes');

//渲染环境监测项：扩展与目录可写（必需项缺失带 no 态，会拦住下一步）
const renderEnvRows=(env)=>{
    let list=$('.install-system-info');
    list.children('div.env-row').remove();
    const icon='<div class="s-ico"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></svg></div>';
    const mkRow=(name,text,cls)=>$( '<div class="sys-item env-row '+cls+'">'+icon+'<div><b>'+name+'</b><span>'+text+'</span></div></div>');
    $.each(env.extensions||{}, (name,e)=>{
        let text=e.purpose||'';
        if(!e.ok) text += e.required ? '（缺失，必需）' : '（缺失，可选）';
        list.append(mkRow(name, text, e.ok?'yes':(e.required?'no':'')));
    });
    $.each(env.writable||{}, (name,ok)=>{
        list.append(mkRow(name, ok?'可写':'不可写，请检查目录权限', ok?'yes':'no'));
    });
}

const systemCheck=async ()=>{
    let result = await request('system');
    if (!result.data || !result.data.vs){
        return NEXT_BTN_FUN.TipsShow(result.msg || '环境监测读取失败，请刷新页面重试');
    }
    $('.install-system-info>div').addClass('yes');
    let phpItem=$('.php_vs').removeClass('php-warn no');
    $('.php-risk-tip').addClass('d-none');
    let env=result.data.env || null;
    let needAck=false;

    // PHP 8.2 硬校验：不达标直接 no 态（拦住下一步），并给出明确文案
    if (env && env.php_ok === false){
        phpItem.addClass('no');
        phpItem.find('span').text('当前 PHP '+env.php_version+'，要求 '+env.php_required+'。请先升级 PHP 再继续安装');
        NEXT_BTN_FUN.TipsShow('PHP 版本不满足要求（当前 '+env.php_version+'，要求 '+env.php_required+'）');
    } else if (result.data.vs.is_php_warning){
        // 未修复 php2shell 只警示不阻断：用 php-warn 态而不是 no 态
        phpItem.addClass('php-warn');
        if (result.data.vs.php_text) phpItem.find('span').text(result.data.vs.php_text);
        if (result.data.vs.tip){
            $('.php-risk-tip').removeClass('d-none').find('.php-risk-tip-text').text(result.data.vs.tip);
        }
        $('.php-risk-ack').removeClass('d-none');
        needAck=!isPhpRiskAcked();
        NEXT_BTN_FUN.TipsShow('当前 PHP 未修复 php2shell，勾选「我已知悉…风险自负，继续安装」后即可继续');
    } else {
        $('.php-risk-ack').addClass('d-none').removeClass('terms-yes');
    }

    if (env) renderEnvRows(env);
    else if (!result.data.curl_exec)$('.curl_exec').addClass('no');

    let blocked = $('.install-system-info>div.no').length>0;
    if (!blocked && !needAck)NEXT_BTN_FUN.removeDisabled();
}

//防抖
function debounce(func, wait) {
    let timeout;
    return function(...args) {
        if (timeout) clearTimeout(timeout);
        timeout = setTimeout(() => {
            func.apply(this, args);
        }, wait);
    };
}

//5秒后强制显示页面
setTimeout(()=>{
    $('body.d-none').removeClass('d-none');
},5000);

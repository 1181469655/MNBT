/**
 * 插件视图统一提示条（替代各 views 内重复的 showMsg 实现）
 *
 * @param {HTMLElement|null} el 提示条元素
 * @param {string} text         提示文案
 * @param {string|boolean} type 'success' / 'error'（兼容布尔 true 表示成功）
 * @param {string} [base]       基础类名，默认 ly-msg
 * @param {string} [showClass]  可见类名，默认 show（zjmf 系列为 zj-msg-show）
 */
window.MnbtUiMsg = function (el, text, type, base, showClass) {
  if (!el) return;
  base = base || 'ly-msg';
  showClass = showClass || 'show';
  var ok = type === true || type === 'success';
  el.textContent = text;
  el.className = base + ' ' + showClass + ' ' + base + '-' + (ok ? 'success' : 'error');
};

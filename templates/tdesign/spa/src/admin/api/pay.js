import { apiGn, apiRequest } from '@/shared/api/http'

const S = { silent: true }

/** 支付方式列表(若支付插件提供) */
export function listPaymentMethods() {
  return apiGn('list_payment_methods', {}, S)
}

/** 保存支付方式(入参为 JSON 字符串,与原 gn=setpaymethods 保持一致) */
export function savePaymentMethods(methods) {
  return apiRequest('post', '/settings/payment-methods', { methods })
}

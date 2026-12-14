import { apiRequest } from '@/shared/api/http'

/** 保存支付方式(入参为 JSON 字符串,与原 gn=setpaymethods 保持一致) */
export function savePaymentMethods(methods) {
  return apiRequest('post', '/settings/payment-methods', { methods })
}

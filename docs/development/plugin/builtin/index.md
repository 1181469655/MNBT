---
title: 内置插件
description: MNBT 内置 PHP 业务插件清单与快速索引
---

# 内置插件

## 业务插件

| 插件 | 说明 | 文档 |
|------|------|------|
| **user_info** | 独立用户系统（注册/登录/个人信息/修改密码） | [用户信息插件](./user-info.md) |
| **balance** | 余额管理（充值/消费/流水，依赖 user_info） | [余额插件](./balance.md) |
| **hosting_shop** | 主机售卖（套餐/购买/自动开通，依赖 user_info + balance） | [主机售卖插件](./hosting-shop.md) |
| **docker_shop** | Docker 商品售卖（套餐/下单/续费） | [Docker 售卖插件](./docker-shop.md) |

## 支付插件

| 插件 | 说明 | 文档 |
|------|------|------|
| **epay** | 易支付（彩虹易支付协议，支付宝/微信/QQ） | [易支付插件](./epay.md) |
| **alipay_official** | 支付宝官方 API（PC + 当面付，RSA2） | [支付宝插件](./alipay-official.md) |

## 集成与示例插件

| 插件 | 说明 | 文档 |
|------|------|------|
| **webhook_notify** | Webhook 通知（主机事件/订单支付，HMAC 签名） | [Webhook 通知](./webhook-notify.md) |
| **shop_frontend** | 售卖前端皮肤（统一品牌落地页 + 用户端页面） | [售卖前端](./shop-frontend.md) |

## 其他

| 插件 | 目录 | 说明 |
|------|------|------|
| domain_shop | `plugins/domain_shop/` | 域名商店：二级域名售卖 + DNSPod DNS 解析 |
| auto_deploy | `plugins/auto_deploy/` | 自动部署插件 |
| qmzl_domain | `plugins/qmzl_domain/` | 启明智联域名注册插件 |
| geetest_captcha | `plugins/geetest_captcha/` | 极验行为验证 4.0 插件 |
| mobile_bridge | `plugins/mobile_bridge/` | 移动端 App 桥接（`/app/v1`） |
| official_site | `plugins/official_site/` | 官网 / 主页系统 |
| realname | `plugins/realname/` | 实名认证插件 |
| resource_pool | `plugins/resource_pool/` | 资源池主机管理插件 |
| zjmfmanager_reserve | `plugins/zjmfmanager_reserve/` | 魔方财务产品分销插件 |

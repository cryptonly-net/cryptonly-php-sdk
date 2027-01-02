<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/**
 * The shapes of what the API takes and returns, for PHPStan and Psalm and for
 * reading. Calls return plain arrays decoded from JSON, with the API's
 * camelCase keys. Amounts are decimal strings, never floats.
 *
 * Import a shape with `@phpstan-import-type Invoice from \Cryptonly\Sdk\Types`.
 *
 * @phpstan-type Network 'tron'|'ethereum'|'bsc'|'base'|'polygon'|'avalanche'|'arbitrum'|'solana'|'bitcoin'|'litecoin'
 * @phpstan-type FeePayer 'merchant'|'customer'
 * @phpstan-type ApiVersion 1|2
 * @phpstan-type Metadata array<string, string>
 * @phpstan-type AssetAmount array{asset: string, amount: string}
 * @phpstan-type ValuedAmount array{amount: string, value: string|null}
 * @phpstan-type Pagination array{nextCursor: string|null, hasMore: bool}
 * @phpstan-type RequestOptions array{idempotencyKey?: string, timeout?: int|float}
 *
 * @phpstan-type NetworkFee array{amount: string, value: string|null, paidBy: FeePayer}
 * @phpstan-type Commission array{amount: string, value: string|null, rate: string|null, paidBy: FeePayer}
 * @phpstan-type Conversion array{
 *     from: AssetAmount,
 *     commission: array{amount: string, value: string|null, rate: string|null, paidBy: FeePayer},
 *     converted: AssetAmount,
 *     rate: string|null,
 *     to: AssetAmount
 * }
 *
 * @phpstan-type InvoiceItem array{name: string, quantity: int, unitPrice: string}
 * @phpstan-type CreateInvoiceParams array{
 *     amount?: string,
 *     currency: string,
 *     reference?: string,
 *     number?: string,
 *     description?: string,
 *     items?: list<InvoiceItem>,
 *     customerId?: string,
 *     metadata?: Metadata,
 *     commissionPaidBy?: FeePayer,
 *     expiresInMinutes?: int,
 *     urls?: array{webhook?: string, success?: string, failure?: string, return?: string},
 *     x402?: bool
 * }
 * @phpstan-type Payment array{
 *     id: string,
 *     status: 'created'|'processing'|'completed'|'suspended'|'failed'|'expired'|'cancelled',
 *     channel: 'address'|'x402',
 *     asset: string,
 *     network: Network,
 *     address: string|null,
 *     txHash: string|null,
 *     rate: string|null,
 *     expected: string,
 *     expectedBreakdown: array{invoice: string, networkFee: string, commission: string, conversionCommission: string},
 *     afterExpiry: bool,
 *     received: string|null,
 *     networkFee: NetworkFee,
 *     commission: Commission|null,
 *     net: ValuedAmount|null,
 *     conversion: Conversion|null,
 *     credited: AssetAmount|null,
 *     valueCurrency: string,
 *     createdAt: string,
 *     completedAt: string|null
 * }
 * @phpstan-type Invoice array{
 *     id: string,
 *     accountId: string,
 *     reference: string|null,
 *     number: string|null,
 *     status: 'created'|'processing'|'paid'|'partially_paid_waiting'|'partially_paid'|'overpaid'|'expired'|'cancelled'|'failed'|'suspended',
 *     statusReason: string|null,
 *     amount: string,
 *     currency: string,
 *     paid: string,
 *     due: string,
 *     overpaid: string,
 *     commissionPaidBy: FeePayer,
 *     underpaymentTolerance: string,
 *     description: string|null,
 *     items: list<InvoiceItem>,
 *     customerId: string|null,
 *     metadata: Metadata,
 *     urls: array{payment: string, x402: string|null, webhook: string|null, success: string|null, failure: string|null, return: string|null},
 *     payments: list<Payment>,
 *     createdVia: 'api'|'dashboard'|null,
 *     apiVersion: ApiVersion,
 *     expiresAt: string,
 *     paidAt: string|null,
 *     createdAt: string,
 *     updatedAt: string
 * }
 * @phpstan-type ListInvoicesParams array{
 *     limit?: int,
 *     cursor?: string,
 *     reference?: string,
 *     status?: string,
 *     createdFrom?: string,
 *     createdTo?: string
 * }
 * @phpstan-type InvoicePage array{data: list<Invoice>, pagination: Pagination}
 *
 * @phpstan-type CreateDepositParams array{
 *     asset: string,
 *     network: string,
 *     reference?: string,
 *     customerId?: string,
 *     metadata?: Metadata,
 *     webhookUrl?: string
 * }
 * @phpstan-type Deposit array{
 *     id: string,
 *     accountId: string,
 *     reference: string|null,
 *     staticWallet: array{id: string, reference: string}|null,
 *     status: 'created'|'processing'|'completed'|'suspended'|'failed'|'expired'|'cancelled',
 *     statusReason: string|null,
 *     asset: string,
 *     network: Network,
 *     requestedNetwork: Network|null,
 *     address: string|null,
 *     minimumAmount: string,
 *     txHash: string|null,
 *     customerId: string|null,
 *     metadata: Metadata,
 *     webhookUrl: string|null,
 *     apiVersion: ApiVersion,
 *     received: string|null,
 *     networkFee: NetworkFee,
 *     commission: Commission|null,
 *     net: ValuedAmount|null,
 *     conversion: Conversion|null,
 *     credited: AssetAmount|null,
 *     valueCurrency: string,
 *     expiresAt: string|null,
 *     completedAt: string|null,
 *     createdAt: string,
 *     updatedAt: string
 * }
 * @phpstan-type ListDepositsParams array{
 *     limit?: int,
 *     cursor?: string,
 *     reference?: string,
 *     staticWalletId?: string,
 *     customerId?: string,
 *     status?: string,
 *     asset?: string,
 *     createdFrom?: string,
 *     createdTo?: string
 * }
 * @phpstan-type DepositPage array{data: list<Deposit>, pagination: Pagination}
 *
 * @phpstan-type CreateStaticWalletParams array{
 *     reference: string,
 *     network: string,
 *     customerId?: string,
 *     metadata?: Metadata,
 *     webhookUrl?: string
 * }
 * @phpstan-type UpdateStaticWalletParams array{metadata?: Metadata, webhookUrl?: string|null}
 * @phpstan-type StaticWalletAsset array{asset: string, minimumAmount: string, networkFee: ValuedAmount|null}
 * @phpstan-type StaticWallet array{
 *     id: string,
 *     accountId: string,
 *     reference: string,
 *     customerId: string|null,
 *     network: Network,
 *     address: string,
 *     status: 'active'|'frozen'|'disabled'|'blocked',
 *     creditedUntil: string|null,
 *     assets: list<StaticWalletAsset>,
 *     metadata: Metadata,
 *     webhookUrl: string|null,
 *     apiVersion: ApiVersion,
 *     lastDepositAt: string|null,
 *     createdAt: string,
 *     updatedAt: string
 * }
 * @phpstan-type CreatedStaticWallet array{
 *     id: string,
 *     accountId: string,
 *     reference: string,
 *     customerId: string|null,
 *     network: Network,
 *     address: string,
 *     status: 'active'|'frozen'|'disabled'|'blocked',
 *     creditedUntil: string|null,
 *     assets: list<StaticWalletAsset>,
 *     metadata: Metadata,
 *     webhookUrl: string|null,
 *     apiVersion: ApiVersion,
 *     lastDepositAt: string|null,
 *     createdAt: string,
 *     updatedAt: string,
 *     isNew: bool
 * }
 * @phpstan-type ListStaticWalletsParams array{
 *     limit?: int,
 *     cursor?: string,
 *     reference?: string,
 *     customerId?: string,
 *     network?: string,
 *     status?: string,
 *     createdFrom?: string,
 *     createdTo?: string
 * }
 * @phpstan-type StaticWalletPage array{data: list<StaticWallet>, pagination: Pagination}
 *
 * @phpstan-type CreateWithdrawalQuoteParams array{
 *     asset: string,
 *     network: string,
 *     address: string,
 *     amount: string,
 *     reference: string,
 *     allowConversion?: bool
 * }
 * @phpstan-type WithdrawalQuote array{
 *     id: string,
 *     reference: string,
 *     asset: string,
 *     network: Network,
 *     address: string,
 *     amount: string,
 *     networkFee: ValuedAmount,
 *     conversion: Conversion|null,
 *     debits: list<AssetAmount>,
 *     valueCurrency: string,
 *     expiresAt: string
 * }
 * @phpstan-type CreateWithdrawalParams array{quoteId: string, metadata?: Metadata, webhookUrl?: string}
 * @phpstan-type Withdrawal array{
 *     id: string,
 *     accountId: string,
 *     reference: string,
 *     status: 'created'|'suspended'|'processing'|'completed'|'failed'|'cancelled',
 *     statusReason: string|null,
 *     asset: string,
 *     network: Network,
 *     address: string,
 *     amount: string,
 *     txHash: string|null,
 *     networkFee: NetworkFee,
 *     conversion: Conversion|null,
 *     debits: list<AssetAmount>,
 *     valueCurrency: string,
 *     quoteId: string|null,
 *     metadata: Metadata,
 *     webhookUrl: string|null,
 *     createdVia: 'api'|'dashboard'|null,
 *     apiVersion: ApiVersion,
 *     completedAt: string|null,
 *     createdAt: string,
 *     updatedAt: string
 * }
 * @phpstan-type ListWithdrawalsParams array{
 *     limit?: int,
 *     cursor?: string,
 *     reference?: string,
 *     status?: string,
 *     asset?: string,
 *     createdFrom?: string,
 *     createdTo?: string
 * }
 * @phpstan-type WithdrawalPage array{data: list<Withdrawal>, pagination: Pagination}
 *
 * @phpstan-type Account array{
 *     id: string,
 *     name: string,
 *     fees: array{
 *         commission: array{rate: string|null, paidBy: FeePayer},
 *         conversion: array{autoRate: string, manualRate: string}
 *     },
 *     autoConversion: array{
 *         mode: 'off'|'all'|'perAsset',
 *         toAsset: string|null,
 *         rules: list<array{fromAsset: string, toAsset: string}>
 *     },
 *     underpaymentTolerance: string
 * }
 * @phpstan-type Balance AssetAmount
 * @phpstan-type AssetNetwork array{
 *     network: Network,
 *     standard: string|null,
 *     contractAddress: string|null,
 *     decimals: int,
 *     addressPattern: string|null,
 *     imageUrl: string|null,
 *     deposit: array{
 *         enabled: bool,
 *         minimumAmount: string,
 *         networkFee: array{amount: string, quotedAt: string}|null
 *     },
 *     withdrawal: array{minimumAmount: string},
 *     v1Code: string
 * }
 * @phpstan-type Asset array{
 *     asset: string,
 *     name: string,
 *     decimals: int,
 *     imageUrl: string|null,
 *     networks: list<AssetNetwork>
 * }
 * @phpstan-type ListAssetsParams array{asset?: string, network?: string}
 * @phpstan-type Currency array{currency: string, name: string, decimals: int, minimumInvoiceAmount: string}
 *
 * @phpstan-type WebhookEvent array{
 *     id: string,
 *     event: string,
 *     apiVersion: 2,
 *     test: bool,
 *     createdAt: string,
 *     data: array<string, mixed>
 * }
 * @phpstan-type EventRecord array{
 *     id: string,
 *     event: string,
 *     apiVersion: ApiVersion,
 *     test: bool,
 *     createdAt: string,
 *     data: mixed,
 *     delivery: array{
 *         status: 'pending'|'retrying'|'succeeded'|'failed',
 *         url: string,
 *         attempts: int,
 *         maxAttempts: int,
 *         lastAttemptAt: string|null,
 *         lastResponseStatus: int|null,
 *         lastError: string|null,
 *         nextAttemptAt: string|null,
 *         deliveredAt: string|null
 *     }
 * }
 * @phpstan-type ListEventsParams array{
 *     limit?: int,
 *     cursor?: string,
 *     event?: string,
 *     status?: string,
 *     resourceId?: string,
 *     createdFrom?: string,
 *     createdTo?: string,
 *     includeTests?: bool
 * }
 * @phpstan-type EventPage array{data: list<EventRecord>, pagination: Pagination}
 *
 * @phpstan-type X402Settlement array{
 *     id: string,
 *     status: 'submitted'|'confirmed'|'credited'|'failed',
 *     accountId: string,
 *     payoutMode: 'wallet'|'balance',
 *     origin: 'facilitator'|'chain',
 *     network: string,
 *     asset: string,
 *     amount: string,
 *     payer: string,
 *     payTo: string,
 *     transaction: string,
 *     errorReason: string|null,
 *     fee: string,
 *     feeCurrency: string|null,
 *     resourceUrl: string|null,
 *     resourceId: string|null,
 *     createdAt: string,
 *     confirmedAt: string|null,
 *     creditedAt: string|null
 * }
 * @phpstan-type X402SettlementList array{data: list<X402Settlement>, total: int, page: int, limit: int, hasMore: bool}
 * @phpstan-type ListX402SettlementsParams array{
 *     page?: int,
 *     limit?: int,
 *     status?: string,
 *     outcome?: 'paid'|'pending'|'failed',
 *     resourceId?: string,
 *     from?: string,
 *     to?: string,
 *     payer?: string,
 *     payTo?: string,
 *     transaction?: string
 * }
 */
final class Types
{
    private function __construct()
    {
    }
}

# تحلیل اکشن‌ها (Actions) — دامنه کاربر و دسترسی مرتبط

این سند فهرست اکشن‌های کاربرمحور پروژه را به همراه توضیح کوتاه فارسی و permission مربوطه جمع‌بندی می‌کند.

- **دامنه:** فقط اکشن‌هایی که مستقیماً از یک متد Controller (یعنی یک endpoint کاربر) فراخوانی می‌شوند.
- **حذف‌شده‌ها:** اکشن‌های خودکار/سیستمی که فقط به‌صورت داخلی توسط اکشن‌های دیگر، سرویس‌ها، listenerها، jobها یا seederها اجرا می‌شوند (فهرست در انتهای سند).
- **منبع permission:** middlewareهای `dept.permission:*` / `can:*` روی مسیرهای `routes/api.php` که به متد Controller فراخوان‌کننده اکشن متصل هستند.
- **نکته:** برخی اکشن‌ها از چند endpoint با permission متفاوت استفاده می‌شوند؛ همه در ستون دسترسی ذکر شده‌اند.

## Approval

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `DecideApprovalRequestAction` | ثبت تصمیم تایید/رد برای مراحل یک درخواست تایید؛ تایید همه مراحل باعث تایید کل درخواست و رد هر مرحله باعث رد کل درخواست می‌شود. | `approvals.view` |

## Bundle

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ArchiveBundleAction` | آرشیو یا بازگردانی یک پک از حالت فعال. | `bundles.archive` |
| `CreateBundleAction` | ایجاد پک جدید همراه با رسانه، BOM، برندینگ، محاسبه قیمت و تولید استعلام‌ها. | `bundles.create` |
| `DeleteBundleAction` | حذف پک و لغو استعلام محصولاتی که در پک دیگری استفاده نمی‌شوند. | `bundles.delete` |
| `UpdateBundleAction` | ویرایش اطلاعات پک، رسانه، BOM و برندینگ و به‌روزرسانی قیمت و استعلام‌ها. | `bundles.edit` |

## Coupon

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `CloseCouponBudgetAction` | بستن بودجه کوپن فصل جاری. | `finance.coupons.manage` |
| `CreateCouponAction` | ایجاد کوپن تخفیف جدید از بودجه فعال با کنترل موجودی. | `sales.coupons.manage` |
| `CreateCouponBudgetAction` | ثبت بودجه کوپن برای یک سال و فصل مشخص. | `finance.coupons.manage` |
| `ReturnCouponAction` | برگشت/ابطال یک کوپن استفاده‌نشده. | `sales.coupons.manage` |
| `UpdateCouponAction` | ویرایش مبلغ کوپن استفاده‌نشده با کنترل موجودی بودجه. | `sales.coupons.manage` |
| `UseCouponAction` | مصرف کوپن روی یک فاکتور، ثبت پرداخت و تبدیل پیش‌فاکتور در صورت امکان. | `sales.coupons.manage` |

## Credit

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApproveCreditAction` | تایید درخواست اعتبار پس از بارگذاری سند امضاشده و صدور کد اعتبار. | `finance.credits.approve` |
| `CancelCreditAction` | لغو درخواست اعتبار در وضعیت‌های مجاز. | `sales.credits.manage` |
| `ConfirmCreditCustomerAction` | ثبت تایید مشتری (نام و تلفن) برای درخواست اعتبار. | `sales.credits.manage` |
| `ConsumeCreditAction` | مصرف اعتبار تاییدشده به‌عنوان پرداخت فاکتور و تبدیل پیش‌فاکتور. | `sales.credits.manage` |
| `CreateCreditAction` | ثبت درخواست اعتبار برای پیش‌فاکتور با کنترل مانده. | `sales.credits.manage` |
| `RejectCreditAction` | رد درخواست اعتبار با دلیل و یادداشت. | `finance.credits.approve` |
| `UploadCreditDocumentAction` | بارگذاری سند امضاشده اعتبار پس از تایید مشتری. | `sales.credits.manage` |

## CRM

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AdvanceLeadFunnelAction` | پیشبرد لید به مرحله بعدی قیف و اجرای اثرات جانبی انتقال. | `marketing.leads.edit` |
| `BuildLeadEvaluationAction` | ساخت خلاصه ارزیابی لید شامل مشتری مشابه و وضعیت واحدها. | `marketing.leads.view` |
| `BuildSecondLeadBriefAction` | ساخت خلاصه پرواسپکتورها و مذاکره‌کنندگان برای لید دوم. | `crm.leads.view` |
| `CompleteLeadAction` | تکمیل اطلاعات لید و تحویل آن به فروش. | `marketing.leads.edit` |
| `CreateLeadAction` | ایجاد لید بازاریابی؛ در صورت وجود مذاکره‌کننده واحد، لید دوم ساخته می‌شود. | `marketing.leads.create` |
| `CreateSecondLeadAction` | ایجاد لید دوم برای مشتری و واحد سازمانی موجود و ارسال به ارزیابی CRM. | `crm.leads.create` |
| `EvaluateSecondLeadAction` | ارزیابی لید دوم و انتخاب پرواسپکتور و مذاکره‌کننده. | `crm.leads.manage` |
| `FinalizeLeadAction` | نهایی‌سازی فروش و پیشبرد لید یک مرحله در قیف. | `sales.input-requests.manage` |
| `ImportLeadsAction` | ورود گروهی لیدها از فایل اکسل با کنترل تکراری‌ها. | `marketing.leads.create` |
| `InvoiceLeadAction` | انتقال لید به مرحله پیش‌فاکتور. | `marketing.leads.edit` |
| `QualifyLeadAction` | تایید یا رد لید در مرحله ارزیابی و انتقال به استخر مربوطه. | `marketing.leads.evaluate` |
| `RejectLeadAction` | رد لید و انتقال آن به استخر سرد با ثبت دلیل. | `marketing.leads.evaluate` |
| `RejectSalesLeadAction` | رد لید توسط فروش و ارسال به استخر سرد. | `sales.input-requests.manage` |
| `RequestLeadAction` | برداشتن یک لید بازاریابی بدون مسئول توسط پرواسپکتور. | `marketing.leads.evaluate` |
| `RequestSalesLeadAction` | برداشتن یک لید فروش بدون مسئول توسط مذاکره‌کننده. | `sales.input-requests.manage` |
| `ReturnLeadToPoolAction` | بازگرداندن لید به استخر اولیه و آزادسازی تخصیص. | `marketing.leads.edit` |
| `ReviveLeadAction` | احیای لید و بازگرداندن آن به مرحله اول قیف با ثبت یادداشت. | `marketing.leads.edit` |
| `SaveCustomerAction` | ایجاد یا ویرایش مشتری همراه با آدرس‌ها و ارتباطات. | `crm.customers.create` / `crm.customers.edit` |
| `SaveLeadAction` | ایجاد یا ویرایش لید و اطلاعات تماس و یادداشت. | `marketing.leads.edit` |
| `ScheduleLeadAction` | زمان‌بندی جلسه/شوروم برای لید تحویل‌شده به فروش. | `marketing.leads.edit` |
| `SetLeadFinalInfoAction` | ثبت بودجه و حجم خرید نهایی لید در مرحله فروش. | `sales.input-requests.manage` |
| `SetLeadProductsAction` | افزودن یا تغییر محصولات درخواستی لید در مرحله فروش. | `sales.input-requests.manage` |

## Data Entry

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AssignDataEntryProductAction` | تخصیص محصول به درخواست ورود داده و ایجاد استعلام قیمت. | `products.create` |

## Finance

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApproveInvoicePaymentAction` | تایید پرداخت در انتظار و تبدیل پیش‌فاکتور در صورت رسیدن به حد نصاب. | `finance.pre-invoices.approve` |
| `ApprovePreInvoiceAction` | تایید کلی پیش‌فاکتور بدون پرداخت در انتظار و تبدیل به تایید مالی. | `finance.pre-invoices.approve` |
| `ExtendInvoicePaymentDueDateAction` | تمدید تاریخ سررسید پرداخت اعتباری. | `finance.payments.pay` |
| `MarkInvoicePaymentBouncedAction` | ثبت برگشت پرداخت چکی. | `finance.payments.pay` |
| `MarkInvoicePaymentOverdueAction` | ثبت سررسید پرداخت اعتباری. | `finance.payments.pay` |
| `MarkInvoicePaymentPaidAction` | تایید پرداخت چکی به‌عنوان پرداخت‌شده. | `finance.payments.pay` |
| `PayInvoicePaymentAction` | تسویه یک ردیف پرداخت در انتظار. | `finance.payments.pay` |
| `RejectInvoicePaymentAction` | رد پرداخت در انتظار با دلیل. | `finance.pre-invoices.approve` |
| `RejectPreInvoiceAction` | رد کلی پیش‌فاکتور با ثبت دلیل بدون تغییر وضعیت. | `finance.pre-invoices.approve` |

## Inquiry

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApproveInquiryAction` | انتخاب تامین‌کننده اصلی استعلام و تایید آن و به‌روزرسانی قیمت پک‌ها. | `inquiries.edit` |
| `AssignInquirySuppliersAction` | تخصیص/حذف تامین‌کنندگان استعلام با همگام‌سازی وضعیت. | `inquiries.edit` |
| `FinalizeInquiryPricingAction` | نهایی‌سازی قیمت‌گذاری استعلام پس از پاسخ همه تامین‌کنندگان. | `inquiries.submit` |
| `PreviewInquirySalePriceAction` | پیش‌نمایش اثر قیمت فروش پیشنهادی روی پک‌های مرتبط. | `sale-pricing.view` |
| `RejectAllInquiryAction` | رد کل استعلام و حذف تامین‌کننده اصلی. | `inquiries.edit` |
| `SaveInquirySalePriceAction` | ثبت قیمت فروش محصول و محاسبه مجدد پک‌ها. | `sale-pricing.edit` |
| `SaveSupplierQuoteAction` | ثبت پاسخ/قیمت تامین‌کننده برای استعلام و تاریخچه. | `inquiries.submit` |
| `UpdateSupplierInquiryPreferenceAction` | فعال/غیرفعال کردن قابلیت استعلام برای محصول و تامین‌کننده. | `products.supplier-inquiry.manage` |

## Lead

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `CreateLeadItemAction` | افزودن قلم (محصول/پک/محصول سفارشی) به لید. | `sales.leads.negotiate` |
| `ProceedLeadItemsAction` | پردازش گروهی اقلام پیش‌نویس و ایجاد استعلام قیمت/درخواست ورود داده. | `sales.leads.negotiate` |
| `SyncLeadItemPriceInquiriesAction` | همگام‌سازی استعلام‌های قیمت اقلام لید. | `sales.leads.negotiate` |

## Operation

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `DeactivateOperationGroupAction` | غیرفعال کردن گروه عملیات و ثبت زمان توقف. | `operations.groups.manage` |

## Pre-Invoice

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AddInvoicePaymentAction` | افزودن پرداخت به سفارش (نقدی/کیف پول) و ثبت آن. | `sales.pre-invoices.manage` |
| `ApproveInvoiceCancellationAction` | تایید درخواست لغو سفارش و اجرای لغو با جریمه. | `finance.pre-invoices.approve` |
| `AutoCancelPreInvoiceAction` | لغو بی‌درنگ پیش‌فاکتور بدون نیاز به تایید مالی. | `sales.pre-invoices.manage` |
| `CreatePreInvoiceAction` | ساخت پیش‌فاکتور از سبد خرید با محاسبه قیمت و کوپن. | `sales.pre-invoices.manage` |
| `RejectInvoiceCancellationAction` | رد درخواست لغو سفارش با دلیل. | `finance.pre-invoices.approve` |
| `RequestInvoiceCancellationAction` | ثبت درخواست لغو سفارش برای تایید مالی. | `sales.pre-invoices.manage` |
| `TransitionInvoiceStatusAction` | انتقال وضعیت فاکتور و اجرای اثرات (زمان‌بندی تولید، آزادسازی ظرفیت). | `sales.pre-invoices.manage` |
| `UploadInvoiceSlaAction` | بارگذاری SLA امضاشده و ثبت تایید مشتری. | `sales.pre-invoices.manage` |

## Price Inquiry

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AttachPriceInquirySupplierAction` | اتصال تامین‌کننده به درخواست استعلام قیمت. | `price-inquiries.manage` |
| `CreatePriceInquiryRequestAction` | ایجاد درخواست استعلام قیمت ۲۴ ساعته برای محصول. | `price-inquiries.request` |
| `DetachPriceInquirySupplierAction` | حذف تامین‌کننده از درخواست استعلام قیمت. | `price-inquiries.manage` |
| `SavePriceInquiryQuoteAction` | ثبت قیمت و زمان تحویل تامین‌کننده برای استعلام. | `price-inquiries.manage` |

## Product

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ArchiveProductAction` | آرشیو محصول و تنوع‌های آن. | `products.archive` |
| `CreateProductAction` | ایجاد محصول و تنوع‌های آن همراه با رسانه. | `products.create` |
| `ListSystematicSuppliersAction` | فهرست تامین‌کنندگان با استعلام سیستمی معتبر برای محصول. | `products.view` |
| `UpdateProductAction` | ویرایش محصول، تنوع‌ها و رسانه‌ها. | `products.edit` |

## Production

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApproveProductionBatchItemsAction` | تایید دریافت اقلام بچ از انبار و ثبت کسری/آسیب. | `production.batches.manage` |
| `BuildOrderQualificationAction` | ساخت نمای پرسش‌های ارزیابی سفارش تحویل‌شده. | `production.batches.view` |
| `CompleteProductionBatchAction` | اتمام بچ تولید پس از تکمیل QC. | `production.batches.manage` |
| `DeliverOrderToCustomerAction` | تحویل کل سفارش به مشتری پس از تکمیل و پرداخت کامل. | `production.batches.manage` |
| `HaltProductionAction` | توقف تولید و انتقال بچ‌های فعال به حالت paused. | `production.batches.manage` |
| `RecordQcScanAction` | ثبت اسکن QC یک واحد تولیدی. | `production.batches.manage` |
| `ReportProductionScrapsAction` | ثبت ضایعات/کسری بچ و ایجاد درخواست جایگزین. | `production.batches.manage` |
| `ResolveProductionScrapRequestAction` | رفع درخواست ضایعات با صدور از انبار یا سفارش تامین. | `production.warehouses.manage` |
| `ResumeProductionAction` | ادامه تولید و بازگرداندن بچ‌ها به وضعیت قبلی. | `production.batches.manage` |
| `SaveOrderQualificationAction` | ثبت پاسخ‌های ارزیابی سفارش و محاسبه میانگین. | `production.batches.manage` |
| `SendProductionBatchToDeliveryAction` | ارسال بچ تکمیل‌شده به واحد تحویل. | `production.batches.manage` |
| `StartProductionBatchAction` | شروع بچ تولید در وضعیت آماده شروع. | `production.batches.manage` |

## Showroom

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `GetShowroomAvailabilityAction` | ساخت نمای ظرفیت روزانه شوروم در بازه تاریخ شمسی. | `marketing.showroom.view` |

## Supplier

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `CreateSupplierAction` | ایجاد تامین‌کننده از طریق فرم و ثبت درخواست تایید. | `suppliers.create` |
| `ImportSuppliersAction` | ورود گروهی تامین‌کنندگان از اکسل (بدون گردش تایید). | `suppliers.create` |
| `UpdateSupplierAction` | ویرایش تامین‌کننده و بازنشانی درخواست تایید. | `suppliers.edit` |

## Supplier Accounting

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApplySupplierCreditAction` | اعمال اعتبار تامین‌کننده روی سفارش تامین. | `supplier-accounting.manage` |

## Supply

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AcceptSupplyOrderAction` | پذیرش سفارش تامین توسط تامین‌کننده و شروع مرحله خرید. | `production.supply-orders.manage` |
| `ApproveSupplyOrderPaymentAction` | تایید دستور پرداخت پرداخت‌شده توسط تامین‌کننده. | `production.supply-orders.manage` |
| `ApproveSupplyOrderRequestAction` | تایید درخواست پرداخت تامین‌کننده توسط مالی. | `production.supply-orders.manage` |
| `CancelSupplyOrderAction` | لغو سفارش تامین و آزادسازی ظرفیت و رزروها. | `production.supply-orders.manage` |
| `CreateOperationDecisionAction` | ثبت تصمیم عملیات برای تاخیر/کسری و ایجاد سفارش/بچ جایگزین. | `production.supply-orders.manage` / `production.batches.manage` |
| `CreateSupplyOrderAction` | ایجاد سفارش تامین برای محصول و تامین‌کننده. | `production.supply-orders.manage` |
| `CreateSupplyOrderPaymentOrdersAction` | ایجاد دستورهای پرداخت برای درخواست تامین. | `finance.supply-orders.approve` |
| `CreateSupplyOrderPaymentRequestAction` | ایجاد درخواست پرداخت تامین‌کننده برای تایید مالی. | `production.supply-orders.manage` |
| `DelaySupplyOrderAction` | ثبت تاخیر و تاریخ جدید تحویل اعلامی تامین‌کننده. | `production.supply-orders.manage` |
| `ListOperationShiftsAction` | فهرست شیفت‌های تولید مناسب برای تاریخ آماده‌سازی مواد. | `production.supply-orders.view` / `production.batches.view` |
| `PaySupplyOrderPaymentOrderAction` | پرداخت دستور پرداخت تامین. | `finance.supply-orders.approve` |
| `RecordSupplyOrderPaymentAction` | ثبت پرداخت مالی به تامین‌کننده. | `production.supply-orders.manage` |
| `RecordWarehouseApprovalAction` | ثبت دریافت واقعی سفارش تامین در انبار. | `production.supply-orders.manage` |
| `RejectSupplyOrderPaymentOrderAction` | رد دستور پرداخت پرداخت‌شده توسط تامین‌کننده. | `production.supply-orders.manage` |
| `RejectSupplyOrderRequestAction` | رد درخواست پرداخت تامین‌کننده توسط مالی. | `finance.supply-orders.approve` / `production.supply-orders.manage` |
| `RejectSupplyOrderStageAction` | رد مرحله خرید/تحویل سفارش تامین و ثبت کسری. | `production.supply-orders.manage` |
| `ReSourceSupplyOrderAction` | تامین مجدد سفارش تامین ردشده با تامین‌کننده جدید. | `production.supply-orders.manage` |
| `SetSupplyOrderFinanceRequirementAction` | تعیین نیاز سفارش تامین به تایید مالی. | `production.supply-orders.manage` |
| `SetSupplyOrderPromisedDeliveryDateAction` | ثبت تاریخ تحویل اعلامی تامین‌کننده. | `production.supply-orders.manage` |
| `SplitSupplyOrderAction` | تقسیم سفارش تامین پس از دریافت جزئی. | `production.supply-orders.manage` |
| `SubmitSupplyOrderRequestAction` | ثبت درخواست پرداخت تامین‌کننده با فاکتور و مبلغ. | `production.supply-orders.manage` |
| `UpdateDelayedSupplyOrderReceiptAction` | به‌روزرسانی فیش و مبلغ سفارش تاخیری نقدی. | `production.supply-orders.manage` |
| `UpdateSupplyOrderPaymentRequestFromUploadAction` | به‌روزرسانی درخواست پرداخت اعتباری پس از بارگذاری فاکتور. | `production.supply-orders.manage` |
| `UpdateSupplyOrderPaymentRequestReceiptAction` | ویرایش فیش درخواست پرداخت بدون نیاز به تایید. | `production.supply-orders.manage` |

---

## اکشن‌های خودکار/سیستمی حذف‌شده

این اکشن‌ها فقط به‌صورت داخلی (توسط اکشن دیگر، سرویس، listener، job یا seeder) اجرا می‌شوند و endpoint کاربر مستقیم ندارند:

`SyncBundleBomAction`, `SyncBundleBrandingsAction`, `SyncBundleMediaAction`, `SyncProductMediaAction`, `SyncInquiryStatusAction`, `SyncInvoiceStageAction`, `SyncInvoiceDelayAction`, `SyncDesignProjectAction`, `SyncLeadMeetingAction`, `SyncContactPhonesAction`, `RecalculateLeadAction`, `RecalculateBundlePriceAction`, `GenerateLeadCodeAction`, `GenerateBundleInquiriesAction`, `GenerateBundleInquiryAction`, `ResolveContactUserAction`, `ResolveCustomerUnitNegotiatorAction`, `ResolveEvaluationCustomerAction`, `ResolveLeadAssignmentAction`, `ResolveCouponCodesAction`, `ResolveDelayedSupplyAction`, `ResolveDelayedComponentSupplyAction`, `ReserveShowroomSlotAction`, `ReleaseShowroomSlotAction`, `AdvanceSalesMeetingStatusAction`, `CompleteSalesMeetingAction`, `SlaLeadAction`, `CheckUnitAvailabilityAction`, `CreateDataEntryRequestAction`, `CreateDesignProjectsAction`, `CreateDesignSnapshotAction`, `DisableUnusedProductInquiriesAction`, `CancelPreInvoiceAction`, `ConvertPreInvoiceIfEligibleAction`, `RecordInvoicePaymentAction`, `ReleaseInvoiceCapacityAction`, `CreatePriceInquiryForProductAction`, `AssignProductSuppliersAction`, `AllocateProductionSlotsAction`, `BuildProductionMonitoringAction`, `CreateReplacementProductionBatchAction`, `DeliverSupplyOrderAction`, `IssueWarehouseStockAction`, `ReleaseOrderProductionAction`, `ResplitDelayedBatchAction`, `ResplitOrderProductionAction`, `ScheduleProductionAction`, `SplitDelayedBatchAction`, `SupplierSync`, `AdjustRejectedComplementaryOrderFinanceAction`, `CreateSupplierCreditAction`, `AdjustDelayedSupplyOrderFinanceAction`, `CompleteSupplyOrderBuyingAction`, `MarkSupplyOrderFinanceApprovedAction`, `RecordOperationDecisionEventAction`, `ReleaseSupplyOrderCapacityAction`, `CreditCustomerWalletAction`, `DebitCustomerWalletAction`, `AttachMediaAction`.

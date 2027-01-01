# تحلیل اکشن‌ها (Actions) — دامنه کاربر و دسترسی مرتبط

این سند فهرست اکشن‌های کاربرمحور پروژه را به همراه توضیح کوتاه فارسی و permission مربوطه جمع‌بندی می‌کند.

- **دامنه:** فقط اکشن‌هایی که مستقیماً از یک متد Controller (یعنی یک endpoint کاربر) فراخوانی می‌شوند.
- **حذف‌شده‌ها:** اکشن‌های خودکار/سیستمی که فقط به‌صورت داخلی توسط اکشن‌های دیگر، سرویس‌ها، listenerها، jobها یا seederها اجرا می‌شوند (فهرست در انتهای سند).
- **منبع permission:** middlewareهای `dept.permission:*` / `can:*` روی مسیرهای `routes/api.php` که به متد Controller فراخوان‌کننده اکشن متصل هستند.
- **نکته:** برخی اکشن‌ها از چند endpoint با permission متفاوت استفاده می‌شوند؛ همه در ستون دسترسی ذکر شده‌اند.

## Bundle

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ArchiveBundleAction` | آرشیو یا بازگردانی یک محصول از حالت فعال. | `bundles.manage` |
| `CreateBundleAction` | ایجاد محصول جدید همراه با رسانه، BOM، برندینگ، محاسبه قیمت و تولید قیمت‌گذاری خرید. | `bundles.manage` / `bundles.manage.own` |
| `DeleteBundleAction` | حذف محصول و لغو قیمت‌گذاری خرید کالاهایی که در محصول دیگری استفاده نمی‌شوند. | `bundles.manage` |
| `UpdateBundleAction` | ویرایش اطلاعات محصول، رسانه، BOM و برندینگ و به‌روزرسانی قیمت و قیمت‌گذاری خرید. | `bundles.manage` |

## Coupon

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `CloseCouponBudgetAction` | بستن بودجه کوپن فصل جاری. | `finance.coupon-budgets.manage` |
| `CreateCouponAction` | ایجاد کوپن تخفیف جدید از بودجه فعال با کنترل موجودی. | `sales.coupons.manage` |
| `CreateCouponBudgetAction` | ثبت بودجه کوپن برای یک سال و فصل مشخص. | `finance.coupon-budgets.manage` |
| `ReturnCouponAction` | برگشت/ابطال یک کوپن استفاده‌نشده. | `sales.coupons.manage` |
| `UpdateCouponAction` | ویرایش مبلغ کوپن استفاده‌نشده با کنترل موجودی بودجه. | `sales.coupons.manage` |
| `UseCouponAction` | مصرف کوپن روی یک فاکتور، ثبت پرداخت و تبدیل پیش‌فاکتور در صورت امکان. | `sales.coupons.manage` |

## Credit

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApproveCreditAction` | تایید درخواست اعتبار پس از بارگذاری سند امضاشده و صدور کد اعتبار. | `finance.credits.manage` |
| `CancelCreditAction` | لغو درخواست اعتبار در وضعیت‌های مجاز. | `sales.credits.manage` |
| `ConfirmCreditCustomerAction` | ثبت تایید مشتری (نام و تلفن) برای درخواست اعتبار. | `sales.credits.manage` |
| `ConsumeCreditAction` | مصرف اعتبار تاییدشده به‌عنوان پرداخت فاکتور و تبدیل پیش‌فاکتور. | `sales.credits.manage` |
| `CreateCreditAction` | ثبت درخواست اعتبار برای پیش‌فاکتور با کنترل مانده. | `sales.credits.manage` |
| `RejectCreditAction` | رد درخواست اعتبار با دلیل و یادداشت. | `finance.credits.manage` |
| `UploadCreditDocumentAction` | بارگذاری سند امضاشده اعتبار پس از تایید مشتری. | `sales.credits.manage` |

## CRM

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AdvanceLeadFunnelAction` | پیشبرد لید به مرحله بعدی قیف و اجرای اثرات جانبی انتقال. | `marketing.leads.manage` |
| `AssignLeadNegotiatorAction` | تغییر مذاکره‌کننده لید در مرحله فروش و همگام‌سازی اتصال واحد و جلسات. | `sales.leads.super-negotiator` |
| `BuildLeadEvaluationAction` | ساخت خلاصه ارزیابی لید شامل مشتری مشابه، وضعیت واحدها، نگوشیتور، تیم لیدها و شرایط ارجاع CRM. | `marketing.input-requests.view` |
| `CompleteLeadAction` | تکمیل اطلاعات لید و تحویل آن به فروش. | `marketing.leads.manage` |
| `CreateLeadAction` | ایجاد لید بازاریابی و ورود آن به صف واحد ارزیابی. | `marketing.leads.manage` |
| `CreateCustomerLeadAction` | ایجاد لید برای مشتری موجود و واحد سازمانی دارای نگوشیتور و ورود به صف ارزیابی. | `crm.customers.manage` |
| `FinalizeLeadAction` | نهایی‌سازی فروش و پیشبرد لید یک مرحله در قیف. | `sales.leads.negotiate` / `sales.leads.super-negotiator` |
| `ImportLeadsAction` | ورود گروهی لیدها از فایل اکسل با کنترل تکراری‌ها. | `marketing.leads.manage` |
| `InvoiceLeadAction` | انتقال لید به مرحله پیش‌فاکتور. | `marketing.leads.manage` |
| `QualifyLeadAction` | پنج حالت ارزیابی: تایید به کارشناس، ارسال به تیم لید، استخر رندم، ارجاع به کارتابل CRM و رد به استخر سرد/مرگ؛ ذخیرهٔ نگوشیتور. | `marketing.input-requests.manage` |
| `CheckCrmReferralEligibilityAction` | بررسی شرط ارجاع به CRM (خرید تحویل‌شده و ارزیابی‌شده در همان واحد + کارشناس CRM متصل). | `marketing.input-requests.manage` |
| `ResolveLeadMarketingSpecialistAction` | تشخیص کارشناس مارکتینگ متصل به لید از تخصیص فعال. | `marketing.input-requests.view` |
| `ResolveCustomerUnitCrmSpecialistAction` | ثبت/به‌روزرسانی اتصال کارشناس CRM به مشتری + واحد سازمانی. | `crm.customers.manage` |
| `EnsureHappyCallAction` | ایجاد رکورد هپی‌کال هنگام تحویل سفارش و مسیریابی به کارشناس CRM یا لیست مدیر. | سیستمی (تحویل سفارش) |
| `RecordHappyCallAssignmentAction` | ثبت یادداشت و نوتیفیکیشن تخصیص/عدم تخصیص هپی‌کال. | سیستمی |
| `RejectLeadAction` | رد لید و انتقال آن به استخر سرد با ثبت دلیل. | `marketing.leads.manage` |
| `RejectSalesLeadAction` | رد لید توسط فروش و ارسال به استخر سرد. | `sales.leads.negotiate` / `sales.leads.super-negotiator` |
| `RequestLeadAction` | برداشت تصادفی لید از استخر بدون کارشناس (`funnel_1_1` با `admin_id = null`). | `marketing.leads.manage` / `marketing.leads.prospector` |
| `RequestSalesLeadAction` | برداشتن یک لید فروش بدون مسئول توسط مذاکره‌کننده. | `sales.leads.negotiate` / `sales.leads.super-negotiator` |
| `ReturnLeadToPoolAction` | بازگرداندن لید به استخر اولیه و آزادسازی تخصیص. | `marketing.leads.manage` |
| `ReviveLeadAction` | احیای لید و بازگرداندن آن به مرحله اول قیف با ثبت یادداشت. | `marketing.leads.manage` |
| `SaveCustomerAction` | ایجاد یا ویرایش مشتری همراه با آدرس‌ها و ارتباطات. | `crm.customers.manage` / `crm.leads.manage` (edit) |
| `SaveLeadAction` | ایجاد یا ویرایش لید و اطلاعات تماس و یادداشت. | `marketing.leads.manage` |
| `ScheduleLeadAction` | زمان‌بندی جلسه/شوروم برای لید تحویل‌شده به فروش. | `marketing.leads.manage` |
| `SetLeadFinalInfoAction` | ثبت بودجه و حجم خرید نهایی لید در مرحله فروش. | `sales.leads.negotiate` / `sales.leads.super-negotiator` |
| `SetLeadProductsAction` | افزودن یا تغییر کالاهای درخواستی لید در مرحله فروش. | `sales.leads.negotiate` / `sales.leads.super-negotiator` |

## Data Entry

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AssignDataEntryProductAction` | تخصیص کالا به درخواست ورود داده و ایجاد استعلام کالا. | `data-entry-requests.manage` |

## Finance

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApproveInvoicePaymentAction` | تایید پرداخت در انتظار و تبدیل پیش‌فاکتور در صورت رسیدن به حد نصاب. | `finance.pre-invoices.manage` |
| `ApprovePreInvoiceAction` | تایید کلی پیش‌فاکتور بدون پرداخت در انتظار و تبدیل به تایید مالی. | `finance.pre-invoices.manage` |
| `ExtendInvoicePaymentDueDateAction` | تمدید تاریخ سررسید پرداخت اعتباری. | `finance.payments.manage` |
| `MarkInvoicePaymentBouncedAction` | ثبت برگشت پرداخت چکی. | `finance.payments.manage` |
| `MarkInvoicePaymentOverdueAction` | ثبت سررسید پرداخت اعتباری. | `finance.payments.manage` |
| `MarkInvoicePaymentPaidAction` | تایید پرداخت چکی به‌عنوان پرداخت‌شده. | `finance.payments.manage` |
| `PayInvoicePaymentAction` | تسویه یک ردیف پرداخت در انتظار. | `finance.payments.manage` |
| `RejectInvoicePaymentAction` | رد پرداخت در انتظار با دلیل. | `finance.pre-invoices.manage` |
| `RejectPreInvoiceAction` | رد کلی پیش‌فاکتور با ثبت دلیل بدون تغییر وضعیت. | `finance.pre-invoices.manage` |

## Inquiry

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApproveInquiryAction` | انتخاب تامین‌کننده اصلی قیمت‌گذاری خرید و تایید آن و به‌روزرسانی قیمت محصولات. | `supply.manager` / `supply.printed-manager` |
| `AssignInquirySuppliersAction` | تخصیص/حذف تامین‌کنندگان قیمت‌گذاری خرید با همگام‌سازی وضعیت. | `supply.manager` / `supply.printed-manager` |
| `FinalizeInquiryPricingAction` | نهایی‌سازی قیمت‌گذاری خرید پس از پاسخ همه تامین‌کنندگان. | `supply.officer` / `supply.printed-officer` |
| `PreviewInquirySalePriceAction` | پیش‌نمایش اثر قیمت فروش پیشنهادی روی محصولات مرتبط. | `sale-pricing.view` |
| `RejectAllInquiryAction` | رد کل قیمت‌گذاری خرید و حذف تامین‌کننده اصلی. | `supply.manager` / `supply.printed-manager` |
| `SaveInquirySalePriceAction` | ثبت قیمت فروش کالا و محاسبه مجدد محصولات. | `sale-pricing.manage` |
| `SaveSupplierQuoteAction` | ثبت پاسخ/قیمت تامین‌کننده برای قیمت‌گذاری خرید و تاریخچه. | `supply.officer` / `supply.printed-officer` |
| `UpdateSupplierInquiryPreferenceAction` | فعال/غیرفعال کردن قابلیت قیمت‌گذاری خرید برای کالا و تامین‌کننده. | `supply.manager` / `supply.printed-manager` |

## Lead

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `CreateLeadItemAction` | افزودن قلم (کالا/محصول/کالای سفارشی) به لید. | `sales.leads.negotiate` |
| `ProceedLeadItemsAction` | پردازش گروهی اقلام پیش‌نویس و ایجاد استعلام کالا/درخواست ورود داده. | `sales.leads.negotiate` |
| `SyncLeadItemPriceInquiriesAction` | همگام‌سازی استعلام‌های کالای اقلام لید. | `sales.leads.negotiate` |

## Pre-Invoice

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AddInvoicePaymentAction` | افزودن پرداخت به سفارش (نقدی/کیف پول) و ثبت آن. | `sales.pre-invoices.manage` / `sales.pre-invoices.manage.own` |
| `ApproveInvoiceCancellationAction` | تایید درخواست لغو سفارش و اجرای لغو با جریمه. | `finance.cancellation-requests.manage` |
| `AutoCancelPreInvoiceAction` | لغو بی‌درنگ پیش‌فاکتور بدون نیاز به تایید مالی (همچنین در انقضای SLA فروش در `funnel_4`). | `sales.pre-invoices.manage` / `sales.pre-invoices.manage.own` |
| `CreatePreInvoiceAction` | ساخت پیش‌فاکتور از سبد خرید با محاسبه قیمت و کوپن. | `sales.pre-invoices.manage` / `sales.pre-invoices.manage.own` |
| `RejectInvoiceCancellationAction` | رد درخواست لغو سفارش با دلیل. | `finance.cancellation-requests.manage` |
| `RequestInvoiceCancellationAction` | ثبت درخواست لغو سفارش برای تایید مالی. | `sales.pre-invoices.manage` / `sales.pre-invoices.manage.own` |
| `TransitionInvoiceStatusAction` | انتقال وضعیت فاکتور و اجرای اثرات (زمان‌بندی تولید، آزادسازی ظرفیت). | `sales.pre-invoices.manage` / `sales.pre-invoices.manage.own` |
| `UploadInvoiceSlaAction` | بارگذاری SLA امضاشده و ثبت تایید مشتری. | `sales.pre-invoices.manage` / `sales.pre-invoices.manage.own` |

## Price Inquiry

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AttachPriceInquirySupplierAction` | اتصال تامین‌کننده به درخواست استعلام کالا. | `price-inquiries.manage` |
| `CreatePriceInquiryRequestAction` | ایجاد درخواست استعلام کالای ۲۴ ساعته برای کالا. | `sales.price-inquiries.manage` |
| `DetachPriceInquirySupplierAction` | حذف تامین‌کننده از درخواست استعلام کالا. | `price-inquiries.manage` |
| `SavePriceInquiryQuoteAction` | ثبت قیمت و زمان تحویل تامین‌کننده برای استعلام کالا. | `price-inquiries.manage` |

## Product

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ArchiveProductAction` | آرشیو کالا و تنوع‌های آن. | `products.manage` |
| `CreateProductAction` | ایجاد کالا و تنوع‌های آن همراه با رسانه. | `products.manage` / `products.manage.own` |
| `ListSystematicSuppliersAction` | فهرست تامین‌کنندگان با قیمت‌گذاری خرید سیستمی معتبر برای کالا. | `products.view` |
| `UpdateProductAction` | ویرایش کالا، تنوع‌ها و رسانه‌ها. | `products.manage` |

## Production

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApproveProductionBatchItemsAction` | تایید دریافت اقلام بچ از انبار و ثبت کسری/آسیب. | `production.operations.manage` |
| `BuildOrderQualificationAction` | ساخت نمای پرسش‌های ارزیابی سفارش تحویل‌شده. | `production.deliveries.view` |
| `CompleteProductionBatchAction` | اتمام بچ تولید پس از تکمیل QC. | `production.operations.manage` |
| `DeliverOrderToCustomerAction` | تحویل کل سفارش به مشتری پس از تکمیل و پرداخت کامل. | `production.deliveries.manage` |
| `HaltProductionAction` | توقف تولید و انتقال بچ‌های فعال به حالت paused. | `production.operations.manage` |
| `RecordQcScanAction` | ثبت اسکن QC یک واحد تولیدی. | `production.operations.manage` |
| `ReportProductionScrapsAction` | ثبت ضایعات/کسری بچ و ایجاد درخواست جایگزین. | `production.operations.manage` |
| `ResolveProductionScrapRequestAction` | رفع درخواست ضایعات با صدور از انبار یا سفارش تامین. | `warehouses.manage` |
| `ResumeProductionAction` | ادامه تولید و بازگرداندن بچ‌ها به وضعیت قبلی. | `production.operations.manage` |
| `SaveOrderQualificationAction` | ثبت پاسخ‌های ارزیابی سفارش و محاسبه میانگین. | `production.deliveries.manage` |
| `SendProductionBatchToDeliveryAction` | ارسال بچ تکمیل‌شده به واحد تحویل. | `production.finalized-batches.manage` |
| `StartProductionBatchAction` | شروع بچ تولید در وضعیت آماده شروع. | `production.operations.manage` |

## Showroom

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `GetShowroomAvailabilityAction` | ساخت نمای ظرفیت روزانه شوروم در بازه تاریخ شمسی. | `marketing.showroom.view` |

## Supplier

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApproveSupplierAction` | تایید تامین‌کننده در انتظار تایید (نیازمند مسئول تامین‌کننده). | `approvals.view` / `supply.manager` / `supply.printed-manager` |
| `CreateSupplierAction` | ایجاد تامین‌کننده از طریق فرم در وضعیت در انتظار تایید. | `suppliers.create` |
| `ImportSuppliersAction` | ورود گروهی تامین‌کنندگان از اکسل در وضعیت در انتظار تایید. | `suppliers.create` |
| `RejectSupplierAction` | رد تامین‌کننده در انتظار تایید همراه با دلیل و یادداشت رد. | `approvals.view` / `supply.manager` / `supply.printed-manager` |
| `UpdateSupplierAction` | ویرایش تامین‌کننده و بازنشانی وضعیت تایید به «در انتظار تایید». | `suppliers.edit` |

## Supplier Accounting

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `ApplySupplierCreditAction` | اعمال اعتبار تامین‌کننده روی سفارش تامین. | `supplier-accounting.manage` |

## Supply

| اکشن | توضیح کوتاه | دسترسی مرتبط |
|---|---|---|
| `AcceptSupplyOrderAction` | پذیرش سفارش تامین توسط تامین‌کننده و شروع مرحله خرید. | `supply.officer` / `supply.printed-officer` |
| `ApproveSupplyOrderPaymentAction` | تایید دستور پرداخت پرداخت‌شده توسط تامین‌کننده. | `supply.officer` / `supply.printed-officer` |
| `ApproveSupplyOrderRequestAction` | تایید درخواست پرداخت تامین‌کننده توسط مالی. | `supply.officer` / `supply.printed-officer` |
| `CancelSupplyOrderAction` | لغو سفارش تامین و آزادسازی ظرفیت و رزروها. | `supply.officer` / `supply.printed-officer` |
| `CreateOperationDecisionAction` | ثبت تصمیم عملیات برای تاخیر/کسری و ایجاد سفارش/بچ جایگزین. | `operation-decisions.manage` |
| `CreateSupplyOrderAction` | ایجاد سفارش تامین برای کالا و تامین‌کننده. | `supply.officer` / `supply.printed-officer` |
| `CreateSupplyOrderPaymentOrdersAction` | ایجاد دستورهای پرداخت برای درخواست تامین. | `finance.supply-order-payment-requests.manage` |
| `CreateSupplyOrderPaymentRequestAction` | ایجاد درخواست پرداخت تامین‌کننده برای تایید مالی. | `supply.officer` / `supply.printed-officer` |
| `DelaySupplyOrderAction` | ثبت تاخیر و تاریخ جدید تحویل اعلامی تامین‌کننده. | `supply.officer` / `supply.printed-officer` |
| `ListOperationShiftsAction` | فهرست شیفت‌های تولید مناسب برای تاریخ آماده‌سازی مواد. | `operation-decisions.view` |
| `PaySupplyOrderPaymentOrderAction` | پرداخت دستور پرداخت تامین. | `finance.supply-order-payment-orders.pay` |
| `RecordSupplyOrderPaymentAction` | ثبت پرداخت مالی به تامین‌کننده. | `supply.officer` / `supply.printed-officer` |
| `RecordWarehouseApprovalAction` | ثبت دریافت واقعی سفارش تامین در انبار. | `warehouses.manage` / `warehouses.manage.own` / `warehouses.view` (assigned warehouse) |
| `RejectSupplyOrderPaymentOrderAction` | رد دستور پرداخت پرداخت‌شده توسط تامین‌کننده. | `supply.officer` / `supply.printed-officer` |
| `RejectSupplyOrderRequestAction` | رد درخواست پرداخت تامین‌کننده توسط مالی. | `finance.supply-order-payment-requests.manage` / `supply.officer` / `supply.printed-officer` |
| `RejectSupplyOrderStageAction` | رد مرحله خرید/تحویل سفارش تامین و ثبت کسری. | `supply.officer` / `supply.printed-officer` |
| `ReSourceSupplyOrderAction` | تامین مجدد سفارش تامین ردشده با تامین‌کننده جدید. | `supply.officer` / `supply.printed-officer` |
| `SetSupplyOrderFinanceRequirementAction` | تعیین نیاز سفارش تامین به تایید مالی. | `supply.officer` / `supply.printed-officer` |
| `SetSupplyOrderPromisedDeliveryDateAction` | ثبت تاریخ تحویل اعلامی تامین‌کننده. | `supply.officer` / `supply.printed-officer` |
| `SplitSupplyOrderAction` | تقسیم سفارش تامین پس از دریافت جزئی. | `supply.officer` / `supply.printed-officer` |
| `SubmitSupplyOrderRequestAction` | ثبت درخواست پرداخت تامین‌کننده با فاکتور و مبلغ. | `supply.officer` / `supply.printed-officer` |
| `UpdateDelayedSupplyOrderReceiptAction` | به‌روزرسانی فیش و مبلغ سفارش تاخیری نقدی. | `supply.officer` / `supply.printed-officer` |
| `UpdateSupplyOrderPaymentRequestFromUploadAction` | به‌روزرسانی درخواست پرداخت اعتباری پس از بارگذاری فاکتور. | `supply.officer` / `supply.printed-officer` |
| `UpdateSupplyOrderPaymentRequestReceiptAction` | ویرایش فیش درخواست پرداخت بدون نیاز به تایید. | `supply.officer` / `supply.printed-officer` |

---

## اکشن‌های خودکار/سیستمی حذف‌شده

این اکشن‌ها فقط به‌صورت داخلی (توسط اکشن دیگر، سرویس، listener، job یا seeder) اجرا می‌شوند و endpoint کاربر مستقیم ندارند:

`SyncBundleBomAction`, `SyncBundleBrandingsAction`, `SyncBundleMediaAction`, `SyncProductMediaAction`, `SyncInquiryStatusAction`, `SyncInvoiceStageAction`, `SyncInvoiceDelayAction`, `SyncDesignProjectAction`, `SyncLeadMeetingAction`, `SyncContactPhonesAction`, `RecalculateLeadAction`, `RecalculateBundlePriceAction`, `GenerateLeadCodeAction`, `GenerateBundleInquiriesAction`, `GenerateBundleInquiryAction`, `ResolveContactUserAction`, `ResolveCustomerUnitNegotiatorAction`, `ResolveEvaluationCustomerAction`, `ResolveLeadAssignmentAction`, `ResolveCouponCodesAction`, `ResolveDelayedSupplyAction`, `ResolveDelayedComponentSupplyAction`, `ReserveShowroomSlotAction`, `ReleaseShowroomSlotAction`, `AdvanceSalesMeetingStatusAction`, `CompleteSalesMeetingAction`, `SlaLeadAction`, `CheckUnitAvailabilityAction`, `CreateDataEntryRequestAction`, `CreateDesignProjectsAction`, `CreateDesignSnapshotAction`, `DisableUnusedProductInquiriesAction`, `CancelPreInvoiceAction`, `ConvertPreInvoiceIfEligibleAction`, `RecordInvoicePaymentAction`, `ReleaseInvoiceCapacityAction`, `CreatePriceInquiryForProductAction`, `AssignProductSuppliersAction`, `AllocateProductionSlotsAction`, `BuildProductionMonitoringAction`, `CreateReplacementProductionBatchAction`, `DeliverSupplyOrderAction`, `IssueWarehouseStockAction`, `ReleaseOrderProductionAction`, `ResplitDelayedBatchAction`, `ResplitOrderProductionAction`, `ScheduleProductionAction`, `SplitDelayedBatchAction`, `SupplierSync`, `AdjustRejectedComplementaryOrderFinanceAction`, `CreateSupplierCreditAction`, `AdjustDelayedSupplyOrderFinanceAction`, `CompleteSupplyOrderBuyingAction`, `MarkSupplyOrderFinanceApprovedAction`, `RecordOperationDecisionEventAction`, `ReleaseSupplyOrderCapacityAction`, `CreditCustomerWalletAction`, `DebitCustomerWalletAction`, `AttachMediaAction`.

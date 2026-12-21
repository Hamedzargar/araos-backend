| Action Name | Persian Short Description | Related Permission |
|---|---|---|
| CreateSupplierAction | ایجاد supplier جدید از طریق فرم ویزارد | suppliers.create |
| ImportSuppliersAction | bulk-import suppliers از فایل اکسل | suppliers.create |
| SupplierSync | همگام‌سازی داده‌های نمرات supplier (work areas, categories, phones, bank accounts, connected goods, documents) | suppliers.edit |
| UpdateSupplierAction | به‌روزرسانی اطلاعات supplier موجود | suppliers.edit |
| AdjustRejectedComplementaryOrderFinanceAction | تنظیم مالی پس از رد سفارش complementary: کاهش payable والد و ایجاد اعتبار بابت عدم تأمین | supplier-accounting.manage |
| ApplySupplierCreditAction | اعمال اعتبار Supplier به سفارش: ایجاد payment order paid با method supplier_credit | supplier-accounting.manage |
| CreateSupplierCreditAction | ایجاد اعتبار Supplier از سفارش لغو شده: لغو order payment orders و بازسازی credit | supplier-accounting.manage |
| CreditCustomerWalletAction | شارژ کیف پول مشتری: افزایش balance و ثبت transaction ledger | finance.credits.manage |
| DebitCustomerWalletAction | دریختن کیف پول مشتری: کاهش balance پس از اعتبار اعتبار sufficient, ثبت transaction ledger | finance.credits.manage |
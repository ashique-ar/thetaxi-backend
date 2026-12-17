# Theme 04 Checkout, Payment, and Status

Phase 5 follows the Executive Redline direction from `D:\projects\cassons\thetaxi\b5aef749-7fa6-43da-a0b8-2d5ba017eb72.png`: compact white sheets, thin dividers, dark order ledgers and red state/action rules. No names, prices, claims or other content come from the reference.

The same shared checkout supports empty/populated carts, add-ons, extra kilometres, promotions, terms, traveller/flight details, quotations and configured payment selections. The success, resume, callback, WebXPay and booking-status owners retain their existing data and security contracts. Sticky checkout summaries become static below 992px.

Legacy audit: `/cart` redirects to `/checkout`; `cart.blade.php` is not its active owner. `booking/success.blade.php` is unreferenced by routes/controllers. The former unregistered mock gateway handler and unsigned mock callback path have been removed from the current local checkout controller. Existing WebXPay unit tests use fake responses and local keys, and do not make a gateway payment.

Theme 04 remains unavailable in production. Automated coverage does not replace the outstanding full visual matrix or explicit design/distinctness approval.

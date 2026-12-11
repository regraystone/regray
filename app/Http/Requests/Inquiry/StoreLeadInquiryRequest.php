<?php

namespace App\Http\Requests\Inquiry;

/**
 * The Inquire page's answers, sent by staff for a lead's client or a direct
 * (walk-in) client. The same fields and rules as the client's own, attachments
 * included (staff attach the plans and photos they were given), except that
 * staff enter the address themselves with the address picker: they never pick
 * from, or see, a client's address book.
 */
class StoreLeadInquiryRequest extends StoreInquiryRequest {}

<?php

namespace App\Http\Requests\Quote;

/**
 * Staff editing an inquiry from the Inquiry list: the same answers as the
 * client's edit, files included (each project's stored ones kept by id, new
 * ones added; InquiryFileUploads). Staff enter the address themselves with
 * the address picker, starting from the one the inquiry has; they never see
 * the client's book.
 */
class UpdateStaffInquiryRequest extends UpdateInquiryRequest
{
    protected function addressSource(): string
    {
        return self::ADDRESS_FROM_PICKER;
    }
}

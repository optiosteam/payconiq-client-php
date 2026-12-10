<?php

declare(strict_types=1);

namespace Optios\Payconiq;

use Optios\Payconiq\Exception\PayconiqApiException;
use Optios\Payconiq\Exception\PayconiqInvalidArgumentException;
use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Exception\PayconiqTransportException;
use Optios\Payconiq\Request\RequestPayment;
use Optios\Payconiq\Request\SearchPayments;
use Optios\Payconiq\Resource\Payment\Payment;
use Optios\Payconiq\Resource\Search\SearchResult;

interface PayconiqApiClientInterface
{
    /**
     * Creates a payment. A payment with a POS ID is created for that static QR code sticker.
     *
     * @throws PayconiqApiException
     * @throws PayconiqInvalidArgumentException when a text is not valid UTF-8
     * @throws PayconiqInvalidResponseException
     * @throws PayconiqTransportException
     */
    public function requestPayment(RequestPayment $requestPayment): Payment;

    /**
     * @throws PayconiqApiException
     * @throws PayconiqInvalidResponseException
     * @throws PayconiqTransportException
     */
    public function getPayment(string $paymentId): Payment;

    /**
     * @throws PayconiqApiException
     * @throws PayconiqTransportException
     */
    public function cancelPayment(string $paymentId): void;

    /**
     * @param int $page starts at 0
     *
     * @throws PayconiqApiException
     * @throws PayconiqInvalidArgumentException when the reference is not valid UTF-8
     * @throws PayconiqInvalidResponseException
     * @throws PayconiqTransportException
     */
    public function searchPayments(SearchPayments $search, int $page = 0, int $size = 50): SearchResult;

    /**
     * The IBAN to refund a succeeded payment to. This does not refund anything.
     *
     * @throws PayconiqApiException
     * @throws PayconiqInvalidResponseException
     * @throws PayconiqTransportException
     */
    public function getRefundIban(string $paymentId): string;
}

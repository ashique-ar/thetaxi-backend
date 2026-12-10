<?php

namespace App\Mail;

use App\Models\Inquiry;
use App\Models\Vehicle\VehicleGroup;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class QuotationRequestConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    public Inquiry $inquiry;
    public array $requestData;
    public VehicleGroup $vehicleGroup;
    public string $quotationNumber;

    /**
     * Create a new message instance.
     */
    public function __construct(Inquiry $inquiry, array $requestData, VehicleGroup $vehicleGroup, string $quotationNumber)
    {
        $this->inquiry = $inquiry;
        $this->requestData = $requestData;
        $this->vehicleGroup = $vehicleGroup;
        $this->quotationNumber = $quotationNumber;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Your Quotation Request Has Been Submitted - {$this->quotationNumber}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $settings = app(\App\Services\WebsiteSettingsService::class);

        return new Content(
            view: 'emails.inquiry-confirmation',
            with: [
                'inquiry' => $this->inquiry,
                'vehicleGroup' => $this->vehicleGroup,
                'typeLabel' => 'Vehicle quotation request',
                'intro' => 'We’ve received your vehicle and trip details. Our team will contact you with an offer.',
                'contactName' => $this->requestData['customer_name'] ?? 'Valued Customer',
                'supportEmail' => $settings->get('company_email', config('mail.support_email', '')),
                'supportPhone' => $settings->get('company_phone', ''),
            ]
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}

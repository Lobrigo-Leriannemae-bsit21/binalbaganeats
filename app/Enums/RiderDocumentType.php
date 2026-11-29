<?php

namespace App\Enums;

enum RiderDocumentType: string
{
    case GovernmentId = 'government_id';
    case DriversLicense = 'drivers_license';
    case OrCr = 'or_cr';
    case Clearance = 'clearance';
    case MotorcyclePhoto = 'motorcycle_photo';
    case AuthorizationLetter = 'authorization_letter';

    public function label(): string
    {
        return match ($this) {
            self::GovernmentId => 'Valid government ID',
            self::DriversLicense => 'Driver’s license',
            self::OrCr => 'OR/CR',
            self::Clearance => 'NBI or Police Clearance',
            self::MotorcyclePhoto => 'Motorcycle photo',
            self::AuthorizationLetter => 'Authorization letter',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::GovernmentId => 'A clear photo or scan of the front of your ID (for example UMID, passport, PhilSys or voter’s ID).',
            self::DriversLicense => 'A clear photo or scan of the front of your license. It must be valid.',
            self::OrCr => 'The Official Receipt and Certificate of Registration of the motorcycle. Put both in one PDF, or upload the CR page.',
            self::Clearance => 'A current NBI or Police Clearance.',
            self::MotorcyclePhoto => 'A clear photo of the motorcycle showing the plate number.',
            self::AuthorizationLetter => 'Needed when the motorcycle is not registered in your name: a signed letter from the owner allowing you to use it.',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::GovernmentId => 'bi-person-vcard',
            self::DriversLicense => 'bi-card-heading',
            self::OrCr => 'bi-file-earmark-text',
            self::Clearance => 'bi-shield-check',
            self::MotorcyclePhoto => 'bi-camera',
            self::AuthorizationLetter => 'bi-envelope-paper',
        };
    }

    /** Only the motorcycle photo has to be an image. The others may also be a PDF. */
    public function imageOnly(): bool
    {
        return $this === self::MotorcyclePhoto;
    }

    /** Every document except the authorization letter is always required. */
    public function alwaysRequired(): bool
    {
        return $this !== self::AuthorizationLetter;
    }
}
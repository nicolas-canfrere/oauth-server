<?php

declare(strict_types=1);

namespace App\Core\Domain\Jwt;

enum RefusalReason: string
{
    case MalformedKey = 'malformed_key';
    case UnsupportedKey = 'unsupported_key';
    case AlgorithmRequired = 'algorithm_required';
    case UnsupportedAlgorithm = 'unsupported_algorithm';
    case KeyAlgorithmMismatch = 'key_algorithm_mismatch';
    case WeakKey = 'weak_key';
    case InvalidKey = 'invalid_key';
    case KeyCannotSign = 'key_cannot_sign';
    case KeyCannotVerify = 'key_cannot_verify';
    case NoPublicForm = 'no_public_form';
    case InvalidType = 'invalid_type';
    case InvalidClaims = 'invalid_claims';
    case InvalidExpectations = 'invalid_expectations';
    case MalformedToken = 'malformed_token';
    case UnsupportedCriticalParameter = 'unsupported_critical_parameter';
    case AlgorithmMismatch = 'algorithm_mismatch';
    case InvalidSignature = 'invalid_signature';
    case UnexpectedType = 'unexpected_type';
    case MalformedClaims = 'malformed_claims';
    case IssuerMismatch = 'issuer_mismatch';
    case AudienceMismatch = 'audience_mismatch';
    case MissingExpiration = 'missing_expiration';
    case Expired = 'expired';
    case NotYetValid = 'not_yet_valid';
    case MalformedKeySet = 'malformed_key_set';
    case MissingKeyId = 'missing_key_id';
    case UnknownKeyId = 'unknown_key_id';
    case AmbiguousKeyId = 'ambiguous_key_id';
    case InvalidConfiguration = 'invalid_configuration';
    case UnreadableKey = 'unreadable_key';
    case KeyNotFound = 'key_not_found';
    case KeyNotAnnounced = 'key_not_announced';
    case AnnouncementDelayNotElapsed = 'announcement_delay_not_elapsed';
    case NoActiveKey = 'no_active_key';
    case UnsupportedAuthenticationMethod = 'unsupported_authentication_method';
    case InvalidClientName = 'invalid_client_name';
    case ClientNotFound = 'client_not_found';
    case ClientNotConfidential = 'client_not_confidential';
    case ClientAlreadyDisabled = 'client_already_disabled';
    case ClientAlreadyActive = 'client_already_active';
    case ClientAuthenticationFailed = 'client_authentication_failed';
}

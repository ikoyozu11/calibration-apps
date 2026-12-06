<?php

namespace App\Authorization;

/**
 * Static role → capability matrix for Instruments Desk.
 *
 * session.cancel remains denied for every role here. Owner-aware cancel rules
 * live in AuthorizeCalibrationSessionCancel (Administrator any / Engineer own).
 */
final class ApplicationCapabilityMap
{
    /**
     * @return list<ApplicationCapability>
     */
    public function capabilitiesFor(ApplicationRoleName $role): array
    {
        return match ($role) {
            ApplicationRoleName::Administrator => [
                ApplicationCapability::MasterdataView,
                ApplicationCapability::InstrumentsView,
                ApplicationCapability::MasterdataManage,
                ApplicationCapability::UsersManage,
                ApplicationCapability::SessionStart,
                ApplicationCapability::SessionRecord,
                ApplicationCapability::SessionComplete,
                ApplicationCapability::DocumentsUpload,
                ApplicationCapability::DocumentsDownload,
                ApplicationCapability::HistoryView,
                ApplicationCapability::SessionHistoryView,
                ApplicationCapability::CertificatesView,
            ],
            ApplicationRoleName::Engineer => [
                ApplicationCapability::MasterdataView,
                ApplicationCapability::InstrumentsView,
                ApplicationCapability::SessionStart,
                ApplicationCapability::SessionRecord,
                ApplicationCapability::SessionComplete,
                ApplicationCapability::DocumentsUpload,
                ApplicationCapability::DocumentsDownload,
                ApplicationCapability::HistoryView,
                ApplicationCapability::SessionHistoryView,
                ApplicationCapability::CertificatesView,
            ],
            ApplicationRoleName::Viewer => [
                ApplicationCapability::InstrumentsView,
                ApplicationCapability::HistoryView,
                ApplicationCapability::CertificatesView,
            ],
        };
    }

    public function allows(ApplicationRoleName $role, ApplicationCapability $capability): bool
    {
        if ($capability === ApplicationCapability::SessionCancel) {
            return false;
        }

        if ($this->blocksForReleaseMode($capability)) {
            return false;
        }

        return in_array($capability, $this->capabilitiesFor($role), true);
    }

    /**
     * Determine whether a capability is blocked by the configured release mode.
     */
    private function blocksForReleaseMode(ApplicationCapability $capability): bool
    {
        $mode = (string) config('calibration.mode', 'read_only');

        if ((bool) config('calibration.read_only', false) || $mode === 'read_only') {
            return in_array($capability, self::allMutationCapabilities(), true);
        }

        if ($mode === 'partial') {
            return in_array($capability, self::calibrationMutationCapabilities(), true);
        }

        if ($mode !== 'operational') {
            return in_array($capability, self::allMutationCapabilities(), true);
        }

        return false;
    }

    /**
     * @return list<ApplicationCapability>
     */
    private static function allMutationCapabilities(): array
    {
        return [
            ApplicationCapability::MasterdataManage,
            ApplicationCapability::UsersManage,
            ApplicationCapability::SessionStart,
            ApplicationCapability::SessionRecord,
            ApplicationCapability::SessionComplete,
            ApplicationCapability::DocumentsUpload,
        ];
    }

    /**
     * @return list<ApplicationCapability>
     */
    private static function calibrationMutationCapabilities(): array
    {
        return [
            ApplicationCapability::SessionStart,
            ApplicationCapability::SessionRecord,
            ApplicationCapability::SessionComplete,
            ApplicationCapability::DocumentsUpload,
        ];
    }
}

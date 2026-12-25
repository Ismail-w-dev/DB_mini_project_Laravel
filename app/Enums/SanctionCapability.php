<?php

namespace App\Enums;

/**
 * Granular capabilities that the Administration may selectively restrict on a user or club account.
 */
enum SanctionCapability: string
{
    case ProposeActivity = 'propose_activity';
    case BookRoom = 'book_room';
    case JoinClub = 'join_club';
    case EditProfile = 'edit_profile';
    case GenerateDocuments = 'generate_documents';
    case RecruitMembers = 'recruit_members';
    case ManageBureau = 'manage_bureau';

    public function label(): string
    {
        return match ($this) {
            self::ProposeActivity => __('Proposer des activités'),
            self::BookRoom => __('Réserver des salles et espaces'),
            self::JoinClub => __('Adhérer à un club'),
            self::EditProfile => __('Modifier le profil et l’adresse e-mail'),
            self::GenerateDocuments => __('Générer ou soumettre des documents'),
            self::RecruitMembers => __('Accepter de nouveaux membres'),
            self::ManageBureau => __('Modifier le bureau du club'),
        };
    }

    /**
     * @return list<self>
     */
    public static function forUsers(): array
    {
        return [
            self::ProposeActivity,
            self::BookRoom,
            self::JoinClub,
            self::EditProfile,
            self::GenerateDocuments,
        ];
    }

    /**
     * @return list<self>
     */
    public static function forClubs(): array
    {
        return [
            self::ProposeActivity,
            self::BookRoom,
            self::RecruitMembers,
            self::ManageBureau,
            self::GenerateDocuments,
        ];
    }

    /**
     * @param  list<self>  $cases
     * @return list<array{key: string, label: string}>
     */
    public static function catalog(array $cases): array
    {
        return array_map(
            fn (self $case) => ['key' => $case->value, 'label' => $case->label()],
            $cases,
        );
    }
}

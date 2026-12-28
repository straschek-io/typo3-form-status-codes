<?php

declare(strict_types=1);

namespace StraschekIo\FormStatusCodes;

use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/** Kept answers in the frontend session, by page, language and form */
final class KeptAnswerStorage
{
    private const SESSION_KEY = 'form_status_codes';

    /** @return array<string, KeptAnswer> by form identifier */
    public function findByPage(FrontendUserAuthentication $user, string $page): array
    {
        return array_map(
            static fn(array $answer): KeptAnswer => new KeptAnswer($answer['html'], $answer['isConfirmation']),
            $this->getAll($user)[$page] ?? []
        );
    }

    public function keep(FrontendUserAuthentication $user, string $page, string $formIdentifier, KeptAnswer $answer): void
    {
        $all = $this->getAll($user);
        $all[$page][$formIdentifier] = ['html' => $answer->html, 'isConfirmation' => $answer->isConfirmation];
        $user->setKey('ses', self::SESSION_KEY, $all);
    }

    public function remove(FrontendUserAuthentication $user, string $page, string $formIdentifier): void
    {
        $all = $this->getAll($user);
        unset($all[$page][$formIdentifier]);
        $all = array_filter($all);
        $user->setKey('ses', self::SESSION_KEY, $all === [] ? null : $all);
    }

    /** @return array<string, array<string, array{html: string, isConfirmation: bool}>> */
    private function getAll(FrontendUserAuthentication $user): array
    {
        $all = $user->getKey('ses', self::SESSION_KEY);

        return is_array($all) ? $all : [];
    }
}

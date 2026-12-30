<?php

/**
 * @file plugins/importexport/csv/shared/processors/AuthorsProcessor.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class AuthorsProcessor
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Process the authors data into the database.
 */

namespace APP\plugins\importexport\csv\shared\processors;

use APP\facades\Repo;
use APP\plugins\importexport\csv\shared\handlers\OrcidHandler;
use APP\publication\Publication;
use APP\submission\Submission;
use PKP\context\Context;
use PKP\user\User;

class AuthorsProcessor
{
    /**
     * Maps raw (trimmed) CSV author entries to the author IDs they produced,
     * populated by process() and processMultiLocale() for the current row.
     *
     * @var array<string,int>
     */
    public static array $csvAuthorEntryToId = [];

    public static function process(
        object $data,
        string $contactEmail,
        int $submissionId,
        Publication $publication,
        int $userGroupId,
        ?Publication $basePublication = null,
        ?User $usernameUser = null,
        ?int $usernameAuthorId = null
    ): void {
        static::$csvAuthorEntryToId = [];

        if (empty($data->authors) && !is_null($basePublication)) {
            static::cloneAuthorsFromBasePublication($basePublication, $publication, $submissionId);
            return;
        }

        $authorsString = static::splitAuthorEntries((string) $data->authors);

        foreach ($authorsString as $index => $authorString) {
            [$givenName, $familyName, $emailAddress, $orcid, $affiliation, $biography] = static::parseAuthorString($authorString, $contactEmail);

            if ($usernameUser && static::csvAuthorMatchesUser($givenName, $familyName, $emailAddress, $usernameUser, $data->locale)) {
                if ($usernameAuthorId) {
                    static::$csvAuthorEntryToId[$authorString] = $usernameAuthorId;
                }
                continue;
            }

            $author = Repo::author()->newDataObject();
            $author->setSubmissionId($submissionId);
            $author->setUserGroupId($userGroupId);
            $author->setEmail($emailAddress);
            $author->setData('publicationId', $publication->getId());

            static::updateAuthorFromCsv($author, $givenName, $familyName, $orcid, $affiliation, $biography, $data->locale, false);
            $author->setIncludeInBrowse(true);
            $author->setSequence($index);

            $authorId = Repo::author()->add($author);
            static::$csvAuthorEntryToId[$authorString] = $authorId;

            if ($index === 0 && is_null($usernameUser)) {
                PublicationProcessor::updatePrimaryContactId($publication, $authorId);
            }
        }
    }

    /**
     * Create an Author from a User and add as primary contact
     */
    public static function addAuthorFromUser(
        User $user,
        Submission $submission,
        Publication $publication,
        Context $context,
        int $userGroupId
    ): int
    {
        $author = Repo::author()->newAuthorFromUser($user, $submission, $context);
        $author->setData('publicationId', $publication->getId());
        $author->setUserGroupId($userGroupId);
        $author->setSubmissionId($submission->getId());

        $authorId = Repo::author()->add($author);

        PublicationProcessor::updatePrimaryContactId($publication, $authorId);

        return $authorId;
    }

    /**
     * Update locale-specific name data on the username-derived author
     */
    public static function updateUsernameAuthorLocale(
        User $user,
        Publication $publication,
        string $locale
    ): void
    {
        $existingAuthors = $publication->getData('authors') ?: [];
        $userEmail = $user->getEmail();

        foreach ($existingAuthors as $author) {
            if (strcasecmp($author->getEmail(), $userEmail) === 0) {
                $givenName = $user->getGivenName($locale) ?: $user->getGivenName($user->getDefaultLocale());
                if ($givenName) {
                    $author->setGivenName($givenName, $locale);
                }

                $familyName = $user->getFamilyName($locale) ?: $user->getFamilyName($user->getDefaultLocale());
                if ($familyName) {
                    $author->setFamilyName($familyName, $locale);
                }

                Repo::author()->dao->update($author);
                return;
            }
        }
    }

    /**
     * Check if a CSV author entry matches a User on all three fields: givenName, familyName, and email.
     * Returns true only when ALL three match (case-insensitive), meaning it's a duplicate.
     */
    private static function csvAuthorMatchesUser(
        string $csvGivenName,
        string $csvFamilyName,
        string $csvEmail,
        User $user,
        string $locale
    ): bool
    {
        if (strcasecmp($csvEmail, $user->getEmail()) !== 0) {
            return false;
        }

        $userGivenName = $user->getGivenName($locale) ?: $user->getGivenName($user->getDefaultLocale()) ?: '';
        if (strcasecmp($csvGivenName, $userGivenName) !== 0) {
            return false;
        }

        $userFamilyName = $user->getFamilyName($locale) ?: $user->getFamilyName($user->getDefaultLocale()) ?: '';
        if (strcasecmp($csvFamilyName, $userFamilyName) !== 0) {
            return false;
        }

        return true;
    }

    /**
     * Clone authors from base publication to new versioned publication
     */
    private static function cloneAuthorsFromBasePublication(
        Publication $basePublication,
        Publication $newPublication,
        int $submissionId
    ): void
    {
        $authors = $basePublication->getData('authors') ?: [];
        if (empty($authors)) {
            return;
        }

        foreach ($authors as $author) {
            $newAuthor = Repo::author()->newDataObject();
            $newAuthor->setSubmissionId($submissionId);
            $newAuthor->setUserGroupId($author->getUserGroupId());
            $newAuthor->setGivenName($author->getGivenName(null), null);
            $newAuthor->setFamilyName($author->getFamilyName(null), null);
            $newAuthor->setEmail($author->getEmail());
            $newAuthor->setData('publicationId', $newPublication->getId());
            $newAuthor->setOrcid($author->getOrcid());
            $newAuthor->setOrcidVerified($author->hasVerifiedOrcid());
            $newAuthor->setBiography($author->getBiography(null), null);
            $newAuthor->setIncludeInBrowse($author->getIncludeInBrowse());
            $newAuthor->setSequence($author->getSequence());

            foreach ($author->getAffiliations() as $affiliation) {
                $newAffiliation = Repo::affiliation()->newDataObject();
                $newAffiliation->setRor($affiliation->getRor());
                $newAffiliation->setName($affiliation->getName());
                $newAuthor->addAffiliation($newAffiliation);
            }

            $newAuthorId = Repo::author()->add($newAuthor);

            if ($author->getId() === $basePublication->getData('primaryContactId')) {
                PublicationProcessor::updatePrimaryContactId($newPublication, $newAuthorId);
            }
        }
    }

    /**
     * Process authors for multi-locale import (adds locale data to existing authors)
     */
    public static function processMultiLocale(
        object $data,
        string $contactEmail,
        int $submissionId,
        Publication $publication,
        int $userGroupId
    ): void {
        static::$csvAuthorEntryToId = [];

        if (empty($data->authors)) {
            return; // No new author data to add
        }

        $authorsString = static::splitAuthorEntries((string) $data->authors);
        $existingAuthors = $publication->getData('authors') ?: [];

        if (empty($existingAuthors)) {
            return;
        }

        $parsedAuthors = array_map(fn (string $authorString) => static::parseAuthorString($authorString, $contactEmail), $authorsString);
        $matchedAuthors = static::matchExistingAuthors($parsedAuthors, $existingAuthors);

        foreach ($authorsString as $index => $authorString) {
            [$givenName, $familyName, $emailAddress, $orcid, $affiliation, $biography] = $parsedAuthors[$index];

            $existingAuthor = $matchedAuthors[$index] ?? null;
            $author = $existingAuthor;
            if (!$author) {
                $author = Repo::author()->newDataObject();
                $author->setSubmissionId($submissionId);
                $author->setUserGroupId($userGroupId);
                $author->setData('publicationId', $publication->getId());
                $author->setEmail($emailAddress);
            }

            static::updateAuthorFromCsv(
                $author,
                $givenName,
                $familyName,
                $orcid,
                $affiliation,
                $biography,
                $data->locale,
                $existingAuthor !== null
            );
            $author->setIncludeInBrowse(true);

            if (!$existingAuthor) {
                $author->setSequence(count($existingAuthors));
            }

            $existingAuthor ? Repo::author()->dao->update($author) : Repo::author()->add($author);
            static::$csvAuthorEntryToId[$authorString] = $author->getId();
        }
    }

    /**
     * Pair each parsed CSV author with at most one existing author of the same email.
     * Authors without an email share the contact email, so an author whose name already matches
     * in any locale is claimed first, and the rest are paired in order.
     *
     * @return array<int,object> existing author by CSV entry index; unmatched entries are left out
     */
    private static function matchExistingAuthors(array $parsedAuthors, iterable $existingAuthors): array
    {
        $unmatchedAuthors = is_array($existingAuthors) ? $existingAuthors : iterator_to_array($existingAuthors);
        $matches = [];

        foreach ([true, false] as $requireSameName) {
            foreach ($parsedAuthors as $index => [$givenName, $familyName, $emailAddress]) {
                if (isset($matches[$index])) {
                    continue;
                }

                foreach ($unmatchedAuthors as $key => $author) {
                    if ($author->getEmail() !== $emailAddress) {
                        continue;
                    }
                    if ($requireSameName && !static::authorHasName($author, $givenName, $familyName)) {
                        continue;
                    }

                    $matches[$index] = $author;
                    unset($unmatchedAuthors[$key]);
                    break;
                }
            }
        }

        return $matches;
    }

    /**
     * Whether the author has this given and family name together in some locale, ignoring case.
     */
    private static function authorHasName(object $author, string $givenName, string $familyName): bool
    {
        if ($givenName === '' && $familyName === '') {
            return false;
        }

        $givenNames = $author->getGivenName(null) ?: [];
        $familyNames = $author->getFamilyName(null) ?: [];

        foreach (array_keys($givenNames + $familyNames) as $locale) {
            if (mb_strtolower($givenNames[$locale] ?? '') === mb_strtolower($givenName)
                && mb_strtolower($familyNames[$locale] ?? '') === mb_strtolower($familyName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Split the authors cell into entries. A semicolon inside quotes stays in that entry.
     *
     * @return string[]
     */
    public static function splitAuthorEntries(string $authors): array
    {
        return static::splitRespectingQuotes($authors, ';', false);
    }

    /**
     * Parse one author entry: Given,Family,Email,ORCID,Affiliation,Biography.
     * Commas inside quotes stay in that field.
     * Several affiliations in that field are separated by `|`.
     */
    public static function parseAuthorString(string $authorString, string $contactEmail): array
    {
        $authorParts = static::splitRespectingQuotes($authorString, ',', true);
        $givenName = $authorParts[0] ?? '';
        $familyName = $authorParts[1] ?? '';
        $emailAddress = $authorParts[2] ?? '';
        $orcid = $authorParts[3] ?? '';
        $affiliation = $authorParts[4] ?? '';
        $biography = $authorParts[5] ?? '';

        if (empty($emailAddress)) {
            $emailAddress = $contactEmail;
        }

        return [$givenName, $familyName, $emailAddress, $orcid, $affiliation, $biography];
    }

    /**
     * Split on a delimiter without breaking quoted regions.
     * Quotes may start mid-field, which str_getcsv does not handle for this author format.
     *
     * @return string[]
     */
    public static function splitRespectingQuotes(string $input, string $delimiter, bool $stripQuotes = false): array
    {
        $parts = [];
        $current = '';
        $inQuotes = false;
        $length = strlen($input);

        for ($i = 0; $i < $length; $i++) {
            if ($input[$i] === '"') {
                $inQuotes = !$inQuotes;
                if (!$stripQuotes) {
                    $current .= $input[$i];
                }
                continue;
            }

            if (!$inQuotes && $input[$i] === $delimiter) {
                $parts[] = trim($current);
                $current = '';
                continue;
            }

            $current .= $input[$i];
        }

        $parts[] = trim($current);

        return $parts;
    }

    /**
     * Update author object with parsed data
     */
    private static function updateAuthorFromCsv(
        object $author,
        string $givenName,
        string $familyName,
        string $orcid,
        string $affiliation,
        string $biography,
        string $locale,
        bool $isExistingAuthor
    ): void {
        if (!$isExistingAuthor || !empty($givenName)) {
            $author->setGivenName($givenName, $locale);
        }
        if (!$isExistingAuthor || !empty($familyName)) {
            $author->setFamilyName($familyName, $locale);
        }

        $normalizedOrcid = OrcidHandler::normalize($orcid);
        if (!empty($normalizedOrcid)) {
            $author->setOrcid($normalizedOrcid);
            $author->setOrcidVerified(true);
        }

        static::applyAffiliations($author, $affiliation, $locale);

        if (!empty($biography)) {
            $author->setBiography($biography, $locale);
        }

        $author->setIncludeInBrowse(true);
    }

    /**
     * Store one affiliation, or several separated by `|`, the same divider funders use for awards.
     * A later locale fills the affiliation at the same position and adds any new ones.
     */
    private static function applyAffiliations(object $author, string $affiliation, string $locale): void
    {
        $names = [];
        foreach (array_map('trim', explode('|', $affiliation)) as $name) {
            if ($name === '') {
                continue;
            }
            $names[] = $name;
        }

        $existingAffiliations = array_values($author->getAffiliations());

        foreach ($names as $index => $name) {
            if (isset($existingAffiliations[$index])) {
                $existingAffiliations[$index]->setName($name, $locale);
                continue;
            }

            $affiliationEntity = Repo::affiliation()->newDataObject();
            $affiliationEntity->setName($name, $locale);
            $author->addAffiliation($affiliationEntity);
        }
    }
}

# Database Schema & Context (MariaDB)

- **Engine:** MariaDB 10.11+ (InnoDB, `utf8mb4_czech_ci`)
- **ORM:** Doctrine ORM (naming strategy: `underscore_number_aware`)
- **Migrations:** NONE. Migrations are not part of this project; the schema is managed manually.
- **Current user:** `$user_id` is read from the environment (the logged-in user).
- **story-editor** always works on the `draft` table, never on `story` directly.

## 1. Entity Relationships

- `story.id` (1) ──── (0..1) `draft.exported_story_id`
  - `story` is the primary table and the source of truth for the site. Most `story` rows were NOT created by story-editor (imported/legacy content, `legacy_id` set) and have NO draft.
  - A `draft` row is created only when (a) a new article is started in story-editor, or (b) an existing story is opened for editing for the first time.
  - Every draft always has exactly one story (`exported_story_id` NOT NULL, FK `ON DELETE RESTRICT`, UNIQUE). The reverse does not hold: a story without a draft is the normal case.

Fields copied between tables: `type`, `title`, `slug`, `perex`, `body`, `legacy_id`.

## 2. Workflows

### New article

1. **Create draft** (single transaction)
   - User enters a title and selects a type (`article`, `message`, `company`).
   - Slug is generated from the title: strip diacritics, lowercase, spaces replaced with `_`. On a collision with an existing `story.slug`, append a numeric suffix.
   - Insert a placeholder into `story`: `type`, `title`, `slug`, `perex=''`, `body=''`, `status='prepared'`.
   - Insert into `draft`: `type`, `title`, `slug`, `status='draft'`, `editor_user_id=$user_id`, `exported_story_id=<new story.id>`.
2. **Edit**
   - story-editor saves directly to the `draft` row (no file storage, unlike the previous editor version).
   - On save, the first paragraph goes into `perex`; the remainder goes into `body`.
3. **"Publish" action** (`K publikování`)
   - Copy `title`, `perex`, `body` from `draft` to its linked `story` (the slug is immutable).
   - Set `draft.status='exported'`.
   - Image processing happens here (future development).
   - Setting `story.status='published'` (and `published_at`, `publisher_user_id`) is a separate publisher step.

### Editing an existing article (the most common flow)

The user always starts by searching in `story`. Do not assume a draft exists: for most stories it does not, until the first edit.

- **B. No draft exists (default case, most stories)**
  - Create a `draft` copying `type`, `title`, `slug`, `perex`, `body`, `legacy_id` from `story`.
  - Set `exported_story_id = story.id`, `editor_user_id=$user_id`, `status='reedited'`.
  - Image processing happens here (future development).
  - From then on, the draft is edited and published as in variant A.
- **A. A draft already exists** (`draft.exported_story_id = story.id`)
  - Reuse it; never create a second draft for the same story.
  - The editor edits that draft; after the first change set `draft.status='reedited'` (from `exported`).
  - On "Publish", overwrite `story.title`, `story.perex`, `story.body`, then set `draft.status='exported'`.

Lookup rule: `SELECT * FROM draft WHERE exported_story_id = :storyId`; if no row, apply B. In code use `DraftService::findOrCreateForStory()` (section 6).

### Deleting

Nothing is deleted. Set `story.status='archived'` and `draft.status='archived'` (if a draft exists).

## 3. Core Tables (DDL)

### `story`
Records for publication, including unpublished placeholders. Create this table first, because `draft` references it.

```sql
CREATE TABLE `story` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('article','message','company') NOT NULL,
  `title` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `perex` text NOT NULL DEFAULT '',
  `body` mediumtext NOT NULL DEFAULT '',
  `status` enum('prepared','published','archived') NOT NULL DEFAULT 'prepared',
  `published_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `legacy_id` int(10) unsigned DEFAULT NULL,
  `publisher_user_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  UNIQUE KEY `uq_type_legacy_id` (`type`,`legacy_id`),
  KEY `idx_story_list` (`type`,`status`,`published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
```

### `draft`
Working table; story-editor saves changes here incrementally.

```sql
CREATE TABLE `draft` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `exported_story_id` int(10) unsigned NOT NULL,
  `type` enum('article','message','company') NOT NULL,
  `title` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `perex` text DEFAULT NULL,
  `body` mediumtext DEFAULT NULL,
  `status` enum('draft','exported','reedited','archived') NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `legacy_id` int(10) unsigned DEFAULT NULL,
  `editor_user_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exported_story_id` (`exported_story_id`),
  KEY `idx_draft_list` (`type`,`status`),
  CONSTRAINT `fk_draft_exported_story`
    FOREIGN KEY (`exported_story_id`) REFERENCES `story` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
```

## 4. Domain Rules & Symfony Specifics

- Slug is generated once and is immutable; uniqueness is enforced only in `story`. `draft.slug` is a copy.
- Create `story` and `draft` in one transaction (story first).
- Draft status flow: `draft` → `exported` → `reedited` → `exported` (on each re-publish) → `archived`.
- A draft with `status='draft'` has never been exported; its story is only a placeholder with empty `perex`/`body`. The public site must read only `story.status='published'`.
- Do not create drafts in bulk or for imported stories; a draft exists only for stories that were edited in story-editor or started there.
- Placeholder rows (`status='prepared'`, empty `perex`/`body`) come only from new articles started in story-editor. Imported stories already have content.
- No hard deletes. Archive via `status='archived'`.
- Doctrine: `Draft::story` is `OneToOne` to `Story`, owning side, not nullable, `onDelete: RESTRICT`. `Story` has no back-reference.
- Do not use Doctrine schema tooling to generate or run migrations.

## 5. Common Query Patterns / Gotchas

- Find a draft for a story: `SELECT * FROM draft WHERE exported_story_id = :storyId`.
- Stories never edited in story-editor (no draft): `SELECT s.* FROM story s LEFT JOIN draft d ON d.exported_story_id = s.id WHERE d.id IS NULL`.
- Open-or-create on edit: look up the draft by `exported_story_id`; create via variant B if missing.
- Never-published new drafts: `draft.status = 'draft'`.
- Placeholder stories must be excluded from listings: filter `story.status = 'published'`.
- `uq_type_legacy_id` on `story` allows multiple NULL `legacy_id` values.

## 6. Doctrine Entities

The schema is managed manually: entities only map it. Namespaces assume `App\Entity`, `App\Enum`, `App\Service`. Put each class/enum in its own file (PSR-4).

### Enums

```php
<?php
namespace App\Enum;

enum StoryType: string
{
    case Article = 'article';
    case Message = 'message';
    case Company = 'company';
}

enum StoryStatus: string
{
    case Prepared = 'prepared';
    case Published = 'published';
    case Archived = 'archived';
}

enum DraftStatus: string
{
    case Draft = 'draft';
    case Exported = 'exported';
    case Reedited = 'reedited';
    case Archived = 'archived';
}
```

### `Story`

```php
<?php
namespace App\Entity;

use App\Enum\StoryStatus;
use App\Enum\StoryType;
use App\Repository\StoryRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StoryRepository::class)]
#[ORM\Table(name: 'story')]
#[ORM\UniqueConstraint(name: 'slug', columns: ['slug'])]
#[ORM\UniqueConstraint(name: 'uq_type_legacy_id', columns: ['type', 'legacy_id'])]
#[ORM\Index(name: 'idx_story_list', columns: ['type', 'status', 'published_at'])]
#[ORM\HasLifecycleCallbacks]
class Story
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(type: 'text', options: ['default' => ''])]
    private string $perex = '';

    #[ORM\Column(type: 'text', length: 16777215, options: ['default' => ''])] // MEDIUMTEXT
    private string $body = '';

    #[ORM\Column(name: 'published_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'legacy_id', type: 'integer', nullable: true, options: ['unsigned' => true])]
    private ?int $legacyId = null;

    #[ORM\Column(name: 'publisher_user_id', type: 'integer', nullable: true, options: ['unsigned' => true])]
    private ?int $publisherUserId = null;

    public function __construct(
        #[ORM\Column(type: 'string', enumType: StoryType::class, length: 10)]
        private StoryType $type,
        #[ORM\Column(type: 'string', length: 255)]
        private string $title,
        #[ORM\Column(type: 'string', length: 255)]
        private string $slug, // set once, no setter (immutable)
        #[ORM\Column(type: 'string', enumType: StoryStatus::class, length: 10)]
        private StoryStatus $status = StoryStatus::Prepared,
    ) {
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getType(): StoryType { return $this->type; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): void { $this->title = $title; }
    public function getSlug(): string { return $this->slug; }
    public function getPerex(): string { return $this->perex; }
    public function setPerex(string $perex): void { $this->perex = $perex; }
    public function getBody(): string { return $this->body; }
    public function setBody(string $body): void { $this->body = $body; }
    public function getStatus(): StoryStatus { return $this->status; }
    public function setStatus(StoryStatus $status): void { $this->status = $status; }
    public function getPublishedAt(): ?\DateTimeImmutable { return $this->publishedAt; }
    public function setPublishedAt(?\DateTimeImmutable $at): void { $this->publishedAt = $at; }
    public function getLegacyId(): ?int { return $this->legacyId; }
    public function getPublisherUserId(): ?int { return $this->publisherUserId; }
    public function setPublisherUserId(?int $id): void { $this->publisherUserId = $id; }
}
```

### `Draft`

```php
<?php
namespace App\Entity;

use App\Enum\DraftStatus;
use App\Enum\StoryStatus;
use App\Enum\StoryType;
use App\Repository\DraftRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DraftRepository::class)]
#[ORM\Table(name: 'draft')]
#[ORM\UniqueConstraint(name: 'uq_exported_story_id', columns: ['exported_story_id'])]
#[ORM\Index(name: 'idx_draft_list', columns: ['type', 'status'])]
#[ORM\HasLifecycleCallbacks]
class Draft
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\Column(type: 'string', enumType: DraftStatus::class, length: 10)]
    private DraftStatus $status = DraftStatus::Draft;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $perex = null;

    #[ORM\Column(type: 'text', length: 16777215, nullable: true)] // MEDIUMTEXT
    private ?string $body = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'legacy_id', type: 'integer', nullable: true, options: ['unsigned' => true])]
    private ?int $legacyId = null;

    public function __construct(
        #[ORM\OneToOne(targetEntity: Story::class)]
        #[ORM\JoinColumn(name: 'exported_story_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
        private Story $story,
        #[ORM\Column(type: 'string', enumType: StoryType::class, length: 10)]
        private StoryType $type,
        #[ORM\Column(type: 'string', length: 255)]
        private string $title,
        #[ORM\Column(type: 'string', length: 255)]
        private string $slug,
        #[ORM\Column(name: 'editor_user_id', type: 'integer', options: ['unsigned' => true])]
        private int $editorUserId,
    ) {
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** Copy a story into a new draft (variant B, first edit of an existing story). */
    public static function fromStory(Story $story, int $editorUserId): self
    {
        $d = new self($story, $story->getType(), $story->getTitle(), $story->getSlug(), $editorUserId);
        $d->perex = $story->getPerex();
        $d->body = $story->getBody();
        $d->legacyId = $story->getLegacyId();
        $d->status = DraftStatus::Reedited;
        return $d;
    }

    /** Copy draft content into its story ("K publikování"). Slug is never touched. */
    public function exportTo(): void
    {
        $this->story->setTitle($this->title);
        $this->story->setPerex($this->perex ?? '');
        $this->story->setBody($this->body ?? '');
        $this->status = DraftStatus::Exported;
    }

    public function archive(): void
    {
        $this->status = DraftStatus::Archived;
        $this->story->setStatus(StoryStatus::Archived);
    }

    /** Editor save: first paragraph -> perex, rest -> body. Marks exported drafts as reedited. */
    public function setContent(string $perex, string $body): void
    {
        $this->perex = $perex;
        $this->body = $body;
        if ($this->status === DraftStatus::Exported) {
            $this->status = DraftStatus::Reedited;
        }
    }

    public function getId(): ?int { return $this->id; }
    public function getStory(): Story { return $this->story; }
    public function getType(): StoryType { return $this->type; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): void { $this->title = $title; }
    public function getSlug(): string { return $this->slug; }
    public function getStatus(): DraftStatus { return $this->status; }
    public function getPerex(): ?string { return $this->perex; }
    public function getBody(): ?string { return $this->body; }
    public function getEditorUserId(): int { return $this->editorUserId; }
}
```

### `DraftService`

```php
<?php
namespace App\Service;

use App\Entity\Draft;
use App\Entity\Story;
use App\Enum\StoryType;
use App\Repository\DraftRepository;
use Doctrine\ORM\EntityManagerInterface;

class DraftService
{
    public function __construct(
        private EntityManagerInterface $em,
        private DraftRepository $draftRepo,
        private SlugGenerator $slugger,
    ) {}

    /**
     * New article: creates a placeholder Story (status prepared, empty perex/body)
     * and its Draft (status draft) in one transaction. Story is inserted first.
     *
     * @throws \InvalidArgumentException            on empty title
     * @throws \Doctrine\DBAL\Exception\UniqueConstraintViolationException
     *         when a concurrent request took the same slug; the EntityManager is closed
     *         after this, so let the exception bubble and let the user resubmit.
     */
    public function create(StoryType $type, string $title, int $userId): Draft
    {
        $title = trim($title);
        if ($title === '') {
            throw new \InvalidArgumentException('Title must not be empty.');
        }

        return $this->em->wrapInTransaction(function () use ($type, $title, $userId): Draft {
            $slug = $this->slugger->uniqueSlug($title);

            $story = new Story($type, $title, $slug);
            $draft = new Draft($story, $type, $title, $slug, $userId); // status = draft

            $this->em->persist($story);
            $this->em->persist($draft);
            $this->em->flush(); // ids available; commit happens at the end of wrapInTransaction

            return $draft;
        });
    }

    /**
     * Edit an existing story: reuse its draft, or create one (variant B).
     * Most stories have no draft until their first edit.
     */
    public function findOrCreateForStory(Story $story, int $userId): Draft
    {
        return $this->em->wrapInTransaction(function () use ($story, $userId): Draft {
            $draft = $this->draftRepo->findOneByStory($story);
            if ($draft === null) {
                $draft = Draft::fromStory($story, $userId); // status = reedited
                $this->em->persist($draft);
                $this->em->flush();
            }
            return $draft;
        });
    }
}
```

### `StoryRepository`

```php
<?php
namespace App\Repository;

use App\Entity\Story;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Story> */
class StoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Story::class);
    }

    public function slugExists(string $slug): bool
    {
        return (bool) $this->createQueryBuilder('s')
            ->select('1')
            ->where('s.slug = :slug')
            ->setParameter('slug', $slug)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** Stories never edited in story-editor (no draft). */
    public function findWithoutDraft(int $limit = 50, int $offset = 0): array
    {
        return $this->createQueryBuilder('s')
            ->leftJoin(\App\Entity\Draft::class, 'd', 'WITH', 'd.story = s')
            ->where('d.id IS NULL')
            ->orderBy('s.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }
}
```

### `DraftRepository`

```php
<?php
namespace App\Repository;

use App\Entity\Draft;
use App\Entity\Story;
use App\Enum\DraftStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Draft> */
class DraftRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Draft::class);
    }

    /** At most one draft per story (UNIQUE exported_story_id). */
    public function findOneByStory(Story $story): ?Draft
    {
        return $this->findOneBy(['story' => $story]);
    }

    /** Drafts not yet exported (placeholder stories), newest first. */
    public function findNeverExported(int $limit = 50): array
    {
        return $this->findBy(['status' => DraftStatus::Draft], ['id' => 'DESC'], $limit);
    }

    /** Drafts with unpublished changes. */
    public function findReedited(int $limit = 50): array
    {
        return $this->findBy(['status' => DraftStatus::Reedited], ['updatedAt' => 'DESC'], $limit);
    }
}
```

`findOneBy(['story' => $story])` works because `story` is the mapped property name (column `exported_story_id`).

### `SlugGenerator`

```php
<?php
namespace App\Service;

use App\Repository\StoryRepository;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Title -> slug: no diacritics, lowercase, separator "_".
 * Uniqueness is checked against `story.slug` only (the only UNIQUE slug index).
 */
class SlugGenerator
{
    private const MAX_LENGTH = 255;
    private AsciiSlugger $slugger;

    public function __construct(private StoryRepository $storyRepo)
    {
        $this->slugger = new AsciiSlugger('cs');
    }

    public function uniqueSlug(string $title): string
    {
        $base = $this->slugger->slug($title, '_')->lower()->toString();
        $base = $base !== '' ? $base : 'bez_nazvu';
        $base = substr($base, 0, self::MAX_LENGTH - 6); // room for "_9999"

        $slug = $base;
        for ($i = 2; $this->storyRepo->slugExists($slug); $i++) {
            $slug = $base . '_' . $i;
        }
        return $slug;
    }
}
```

Gotchas:
- Requires `symfony/string`.
- Existence check is not race-proof: the DB UNIQUE index on `story.slug` is the final guard. If `DraftService::create()` fails with `UniqueConstraintViolationException`, the EntityManager is closed and cannot be reused; show an error and let the user resubmit.
- Slug is generated only on creation; re-publishing never changes it.

Notes:
- Doctrine orders inserts by dependency, so `story` is inserted before `draft`.
- `create()` and `findOrCreateForStory()` flush themselves. `exportTo()`, `archive()` and `setContent()` only change entities in memory, so call `flush()` after them.
- `updated_at` is maintained by the DB (`ON UPDATE`) and by `touch()`; both agree.
- `Story` has no slug setter, so the slug is immutable by design.

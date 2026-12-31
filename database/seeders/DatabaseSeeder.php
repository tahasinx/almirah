<?php

namespace Database\Seeders;

use App\Drive\BlobStore;
use App\Drive\Drive;
use App\Drive\Role;
use App\Drive\Sharing;
use App\Models\Node;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/** An invented furniture maker with a few weeks of work in its almirah. The password of everybody is "password". */
class DatabaseSeeder extends Seeder
{
    private Carbon $today;

    public function __construct(private readonly Drive $drive, private readonly BlobStore $blobs, private readonly Sharing $sharing) {}

    public function run(): void
    {
        if (User::query()->exists()) {
            $this->command->warn('There are accounts already. The demo needs an empty database.');

            return;
        }
        Mail::fake();
        $this->today = Carbon::now()->startOfDay();

        $this->at(60);
        [$rina, $tanvir, $farhana, $imran] = array_map(fn (array $who) => User::create([
            'name' => $who[0], 'email' => "$who[1]@almirah.test", 'password' => 'password', 'is_admin' => $who[1] === 'rina',
            'quota' => $who[2] * 1024 ** 2, 'locale' => $who[3],
        ]), [['Rina Akter', 'rina', 25, 'en'], ['Tanvir Hasan', 'tanvir', 500, 'en'], ['Farhana Chowdhury', 'farhana', 500, 'en'], ['Imran Kabir', 'imran', 250, 'bn']]);

        $this->at(52);
        $quotations = $this->folder($rina, null, 'Quotations', ['color' => null]);
        $designs = $this->folder($rina, null, 'Designs', ['color' => 'teal', 'description' => 'Drawings that the workshop builds from. The newest version counts.']);
        $contracts = $this->folder($rina, null, 'Contracts', ['color' => 'red']);
        $accounts = $this->folder($rina, null, 'Accounts', ['color' => 'green']);
        $safety = $this->folder($rina, null, 'কারখানার নিরাপত্তা', ['color' => 'orange']);
        $this->sharing->withPerson($rina, $designs, $tanvir->email, Role::Writer);
        $this->sharing->withPerson($rina, $designs, $imran->email, Role::Commenter);
        $this->sharing->withPerson($rina, $accounts, $farhana->email, Role::Writer);
        $this->sharing->withPerson($rina, $safety, $imran->email, Role::Writer);

        $this->at(48, 11);
        $this->file($rina, $contracts, 'Rent agreement workshop.pdf');
        $this->file($rina, $contracts, 'Fire insurance 2026.pdf');
        $this->file($rina, null, 'Logo.svg');
        $this->file($imran, $safety, 'Safety rules.pdf', 'নিরাপত্তা নিয়ম.pdf');

        $this->at(33, 10);
        foreach (['Bookshelf S7.png', 'Teacher table T4.png', 'Waiting bench B5.png', 'Materials.md'] as $name) {
            $this->file($tanvir, $designs, $name);
        }
        $chair = $this->file($tanvir, $designs, 'Chair C12.png');
        $parts = $this->folder($tanvir, $designs, 'Cut lists');
        $this->file($tanvir, $parts, 'cut-list.json', 'Chair C12.json');

        $this->at(23, 15);
        $this->file($rina, $quotations, 'Q-118 Lakeview School.pdf');
        $this->file($farhana, $accounts, 'Tax summary 2025-26.xlsx');
        $photos = $this->folder($tanvir, null, 'Catalogue pictures', ['color' => 'purple']);
        foreach (['Dining room.jpg', 'Reading corner.jpg', 'Office desk.jpg'] as $name) {
            $this->file($tanvir, $photos, $name);
        }
        $this->sharing->withPerson($tanvir, $photos, $rina->email, Role::Writer);

        $this->at(14, 9);
        $hotel = $this->file($rina, $quotations, 'Q-119 Hotel Meghna Bay.pdf');
        $this->sharing->withLink($rina, $hotel, Role::Reader, 'meghna', $this->today->copy()->addDays(20));
        $this->file($rina, null, 'Floor plan workshop.png');
        $this->file($rina, null, 'Company profile.pptx');

        $this->at(9, 16);
        $this->comment($imran, $chair, 'The back legs crack when we cut them at 28 mm. Can we go to 32?');
        $this->at(8, 10);
        $this->comment($tanvir, $chair, 'Yes. I change the drawing before the hotel order starts.', reply: true);

        $this->at(5, 12);
        $this->file($farhana, $accounts, 'Working hours December.xlsx');
        $this->file($farhana, $accounts, 'Cash book December.csv');
        $this->file($rina, $contracts, 'Supply of teak 2027.docx');
        $this->at(4, 17);
        $clinic = $this->file($rina, $quotations, 'Q-120 Clinic (first).pdf', 'Q-120 Clinic.pdf');

        $this->at(3, 11);
        $this->file($rina, null, 'Meeting 28 December.md', 'Meeting notes.md');
        $prices = $this->file($rina, null, 'Price list 2027.xlsx');
        $this->comment($farhana, $prices, 'Checked. The desk was missing its new price, now it is right.', access: true);

        $this->at(2, 14);
        $this->drive->replaceContent($rina, $clinic, $this->blobs->put(database_path('demo/Q-120 Clinic.pdf')));
        $letter = $this->file($rina, null, 'Letter to customers.docx');
        $old = $this->file($rina, null, 'Letter to customers.docx', 'Letter to customers, old.docx');
        $this->file($rina, null, 'Stock list.csv');

        $this->at(1, 10);
        $catalogue = $this->file($rina, null, 'Catalogue 2027.pdf');
        $this->sharing->withPerson($rina, $catalogue, $tanvir->email, Role::Commenter);
        $this->sharing->withLink($rina, $catalogue, Role::Reader);
        $this->comment($tanvir, $catalogue, 'Page 2 needs the picture with the lamp. I put it into "Catalogue pictures".');
        $this->drive->trash($rina, $old);
        foreach ([$catalogue, $prices, $designs] as $node) {
            $this->drive->star($rina, $node, true);
        }
        $this->drive->viewed($rina, $letter);

        Carbon::setTestNow();
    }

    private function at(int $daysAgo, int $hour = 9): void
    {
        Carbon::setTestNow($this->today->copy()->subDays($daysAgo)->setTime($hour, 20));
    }

    /** @param array<string, mixed> $more */
    private function folder(User $by, ?Node $parent, string $name, array $more = []): Node
    {
        return $this->drive->createFolder($by, $parent, $name, $more);
    }

    private function file(User $by, ?Node $parent, string $source, ?string $name = null): Node
    {
        Carbon::setTestNow(Carbon::now()->addMinutes(7));

        return $this->drive->createFile($by, $parent, $name ?? $source, $this->blobs->put(database_path("demo/$source")));
    }

    private function comment(User $by, Node $node, string $body, bool $reply = false, bool $access = false): void
    {
        if ($access) {
            $this->sharing->withPerson($node->owner()->firstOrFail(), $node, $by->email, Role::Commenter);
        }
        $node->comments()->create(['user_id' => $by->id, 'body' => $body, 'parent_id' => $reply ? $node->comments()->whereNull('parent_id')->value('id') : null]);
        $this->drive->log($node, $by, 'commented');
    }
}

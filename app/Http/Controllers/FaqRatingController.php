<?php

namespace App\Http\Controllers;

use App\Models\BusinessFaq;
use App\Models\BusinessFaqFeedback;
use App\Services\FaqRatings;
use App\Services\FaqRatingReport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class FaqRatingController extends Controller
{
    private const KEY = 'regex:/\A(?:(?:business|help):[1-9][0-9]{0,17}:[1-9][0-9]{0,8}|(?:category:[1-9][0-9]{0,17}|top:1):[1-9][0-9]{0,8}:[0-9a-f]{64})\z/';

    public function index(Request $request, FaqRatingReport $report)
    {
        $sources = FaqRatingReport::SOURCES;
        $filters = FaqRatingReport::FILTERS;
        $sorts = FaqRatingReport::SORTS;
        $read = static function ($name, $options) use ($request) {
            $value = $request->query($name);
            return is_string($value) && isset($options[$value]) ? $value : array_key_first($options);
        };
        $source = $read('source', $sources);
        $filter = $read('filter', $filters);
        $sort = $read('sort', $sorts);
        $ratings = $report->listing($source, $filter, $sort);

        return view('Admin.faqs.ratings', compact('sources','filters','sorts','source','filter','sort','ratings'));
    }

    public function states(Request $request)
    {
        $data = $request->validate(['keys'=>['required','array','max:250'], 'keys.*'=>['string',self::KEY]]);
        return response()->json(['votes'=>FaqRatings::states($request->user()->id, $data['keys'])])
            ->header('Cache-Control','private, no-store');
    }

    public function vote(Request $request)
    {
        $data = $request->validate(['key'=>['required','string',self::KEY], 'is_helpful'=>'required|boolean']);
        $key = $data['key'];
        $user = $request->user()->id;
        $choice = (bool) $data['is_helpful'];
        $businessFaq = FaqRatings::validateAnswer($key);
        $existing = FaqRatings::states($user, [$key]);
        if (!isset($existing[$key])) {
            try {
                DB::transaction(function () use ($user, $key, $choice, $businessFaq) {
                    BusinessFaqFeedback::create(['answer_key'=>$key, 'user_id'=>$user,
                        'business_faq_id'=>$businessFaq, 'is_helpful'=>$choice]);
                    if ($businessFaq && !BusinessFaq::whereKey($businessFaq)->where('status', 1)
                        ->increment($choice ? 'helpful_count' : 'not_helpful_count')) {
                        abort(404);
                    }
                }, 3);
            } catch (UniqueConstraintViolationException $e) {
                // Read after rollback, outside the losing transaction's snapshot.
                $existing = FaqRatings::states($user, [$key]);
                if (!isset($existing[$key])) throw $e;
            }
        }
        return response()->json(['vote'=>$existing[$key] ?? $choice, 'already_voted'=>isset($existing[$key])],
            isset($existing[$key]) ? 409 : 201)->header('Cache-Control','private, no-store');
    }
}

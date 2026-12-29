<?php

namespace App\Features\Customers\Controllers;

use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Models\ConcertFamilyShare;
use App\Features\Concerts\Requests\CreateConcertFamilyShareRequest;
use App\Features\Concerts\Services\ConcertFamilyShares;
use App\Features\Customers\Requests\AcceptMobileFamilyInvitationRequest;
use App\Features\Customers\Requests\CustomerCompetitionsRequest;
use App\Features\Customers\Services\CustomerMobileFamily;
use App\Features\Families\Models\CustomerFamilyMember;
use App\Features\Families\Requests\SaveFamilyMemberRequest;
use App\Features\Families\Services\CustomerFamilies;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\Request;

class CustomerMobileFamilyController extends Controller
{
    public function index(CustomerCompetitionsRequest $request, CustomerMobileFamily $family)
    {
        return ApiResponse::success('My Family returned.', $family->page($request->user()));
    }

    public function store(SaveFamilyMemberRequest $request, CustomerFamilies $families, CustomerMobileFamily $family)
    {
        return ApiResponse::success($families->change($request->user(), $request->validated()), $family->page($request->user()));
    }

    public function accept(AcceptMobileFamilyInvitationRequest $request, CustomerFamilyMember $member, CustomerFamilies $families, CustomerMobileFamily $family)
    {
        $families->accept($request->user(), $member, $request->validated('token'));

        return ApiResponse::success('Family invitation accepted.', $family->page($request->user()));
    }

    public function shares(Request $request, Concert $concert, CustomerMobileFamily $family)
    {
        return ApiResponse::success('Concert family sharing returned.', $family->shares($request->user(), $concert));
    }

    public function share(CreateConcertFamilyShareRequest $request, Concert $concert, ConcertFamilyShares $shares, CustomerMobileFamily $family)
    {
        $shares->create($request->user(), $concert, $request->validated());

        return ApiResponse::success('Family invitation created.', $family->shares($request->user(), $concert), 201);
    }

    public function renew(Request $request, Concert $concert, ConcertFamilyShare $share, ConcertFamilyShares $shares, CustomerMobileFamily $family)
    {
        abort_unless($share->concert_id === $concert->id && $share->user_id === $request->user()->id, 404);
        $shares->renew($request->user(), $share);

        return ApiResponse::success('Family invitation renewed.', $family->shares($request->user(), $concert));
    }

    public function revoke(Request $request, Concert $concert, ConcertFamilyShare $share, ConcertFamilyShares $shares, CustomerMobileFamily $family)
    {
        abort_unless($share->concert_id === $concert->id && $share->user_id === $request->user()->id, 404);
        $shares->revoke($share);

        return ApiResponse::success('Family access revoked.', $family->shares($request->user(), $concert));
    }
}

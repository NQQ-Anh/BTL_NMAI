<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $bookings = Booking::with(['movie', 'payment'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $bookings,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'movie_id' => 'required|exists:movies,id',
            'show_time' => 'required|date',
            'seats' => 'required|integer|min:1',
            'total_price' => 'required|numeric',
        ]);

        $booking = Booking::create([
            'user_id' => $request->user()->id,
            'movie_id' => $validated['movie_id'],
            'show_time' => $validated['show_time'],
            'seats' => $validated['seats'],
            'total_price' => $validated['total_price'],
            'status' => 'pending',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Booking created successfully',
            'data' => $booking,
        ], 201);
    }

    public function show(string $id)
    {
        $booking = Booking::with(['movie', 'payment'])->findOrFail($id);

        if ((int) $booking->user_id !== (int) $this->userId()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => $booking,
        ]);
    }

    private function userId(): int
    {
        return (int) request()->user()->id;
    }
}

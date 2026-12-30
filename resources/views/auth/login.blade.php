<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — NusaPeta WebGIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-slate-900/90 border border-slate-800 rounded-2xl p-6 shadow-2xl space-y-5">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-sky-500 to-emerald-500 flex items-center justify-center font-bold text-slate-950 shadow-lg">
                NP
            </div>
            <div>
                <h1 class="text-base font-semibold text-white">Masuk ke NusaPeta WebGIS</h1>
                <p class="text-xs text-slate-400">Portal Geospasial Bencana, Pertanian &amp; Fasilitas Publik</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="p-3 rounded-lg bg-rose-950/60 border border-rose-500/40 text-xs text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="block text-xs font-medium text-slate-300 mb-1">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                    placeholder="nama@nusapeta.id"
                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:border-sky-500">
            </div>

            <div>
                <label for="password" class="block text-xs font-medium text-slate-300 mb-1">Kata Sandi</label>
                <input id="password" name="password" type="password" required
                    placeholder="••••••••"
                    class="w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:border-sky-500">
            </div>

            <div class="flex items-center justify-between text-xs">
                <label class="flex items-center gap-2 text-slate-400 cursor-pointer">
                    <input type="checkbox" name="remember" class="rounded accent-sky-500">
                    <span>Ingat saya</span>
                </label>
                <a href="{{ route('webgis.index') }}" class="text-sky-400 hover:underline">Kembali ke Peta Publik</a>
            </div>

            <button type="submit" class="w-full py-2.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white text-sm font-semibold transition">
                Masuk
            </button>
        </form>

        <!-- Akun Demo RBAC -->
        <div class="pt-4 border-t border-slate-800 space-y-2">
            <div class="text-[11px] text-slate-400 font-medium">Akun Demo RBAC (kata sandi: <span class="font-mono text-slate-200">password</span>):</div>
            <div class="grid grid-cols-3 gap-2 text-[11px]">
                <button type="button" onclick="fillDemo('publik@nusapeta.id')" class="py-1.5 px-2 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200">
                    Publik
                </button>
                <button type="button" onclick="fillDemo('analis@nusapeta.id')" class="py-1.5 px-2 rounded-lg bg-sky-950/70 hover:bg-sky-900/70 border border-sky-500/40 text-sky-300">
                    Analis
                </button>
                <button type="button" onclick="fillDemo('admin@nusapeta.id')" class="py-1.5 px-2 rounded-lg bg-amber-950/70 hover:bg-amber-900/70 border border-amber-500/40 text-amber-300">
                    Admin ETL
                </button>
            </div>
        </div>
    </div>

    <script>
        function fillDemo(email) {
            document.getElementById('email').value = email;
            document.getElementById('password').value = 'password';
        }
    </script>
</body>
</html>

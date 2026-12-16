-- Supabase Storage buckets. Public user-facing assets are readable; KYC documents stay private.
INSERT INTO storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
VALUES
  ('avatars', 'avatars', true, 3145728, ARRAY['image/jpeg','image/png','image/webp']),
  ('games', 'games', true, 4194304, ARRAY['image/jpeg','image/png','image/webp']),
  ('evidence', 'evidence', true, 20971520, ARRAY['image/jpeg','image/png','image/webp','video/mp4','video/quicktime']),
  ('kyc', 'kyc', false, 6291456, ARRAY['image/jpeg','image/png','application/pdf'])
ON CONFLICT (id) DO UPDATE SET
  name = EXCLUDED.name,
  public = EXCLUDED.public,
  file_size_limit = EXCLUDED.file_size_limit,
  allowed_mime_types = EXCLUDED.allowed_mime_types;

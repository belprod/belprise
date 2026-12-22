/** Boot data of the download page of a transfer (see PublicController::transfer). */

export type PageLinkType = 'website' | 'instagram' | 'linkedin' | 'facebook' | 'youtube' | 'vimeo' | 'tiktok' | 'x' | 'behance' | 'other';

export interface PageLink {
  type: PageLinkType;
  url: string;
  label: string;
}

export interface DownloadPageInfo {
  name: string;
  logoUrl: string | null;
  background: { type: 'color' | 'image' | 'video'; imageUrl: string | null; videoUrl: string | null; stillUrl: string | null };
  welcomeText: string;
  links: PageLink[];
}

export interface TransferFileInfo {
  path: string;
  size: number;
  url: string;
}

export type TransferBoot =
  | {
      page: 'transfer';
      organization: DownloadPageInfo;
      transfer: { title: string; message: string; size: number; expiresAt: string; files: TransferFileInfo[]; zipUrl: string | null };
    }
  | { page: 'transferExpired'; organization: DownloadPageInfo; expiredAt: string };

import { memo } from "react";
import { Outlet } from "react-router-dom";

import AppHeader from "./AppHeader";
import SignupCard from "@/components/SignupCard";

function AppLayoutContent() {
  return (
    <div className="flex min-w-0 flex-1 flex-col bg-muted/40 dark:bg-background">
      <AppHeader />
      {/* `overflow-x-clip`, not `-hidden`: hidden on one axis computes the
          other to `auto`, which makes this a scroll container — and a sticky
          descendant then sticks to a box that never scrolls, so it does not
          stick at all (the editor's Publishing card). `clip` cuts the same
          horizontal overflow without creating one. */}
      <main className="flex-1 overflow-x-clip">
        <SignupCard />
        <Outlet />
      </main>
    </div>
  );
}

export default memo(AppLayoutContent);

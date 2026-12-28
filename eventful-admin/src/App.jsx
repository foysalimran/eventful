import { memo } from "react";
import { HashRouter, Route, Routes } from "react-router-dom";
import "./App.css";

import { ThemeProvider } from "@/components/theme-provider";
import { Toaster } from "@/components/ui/toaster";
import Layout from "./components/Layout";
import AppLayout from "./components/layout/AppLayout";
import AdminMenuScrollFix from "./components/layout/AdminMenuScrollFix";
import { ROUTES } from "./routes";
function AppRoutes() {
  return (
    <ThemeProvider defaultTheme="light" storageKey="eventful-theme">
    <Routes>
      <Route
        element={
          <Layout>
            <AppLayout />
          </Layout>
        }
      >
        {ROUTES.map((route) => (
          <Route key={route.path} path={route.path} element={<route.Component />} />
        ))}
      </Route>
    </Routes>
    </ThemeProvider>
  );
}

const MemoRoutes = memo(AppRoutes);

function App() {
  return (
    <HashRouter>
      <AdminMenuScrollFix />
      <MemoRoutes />
      <Toaster />
    </HashRouter>
  );
}

export default App;
